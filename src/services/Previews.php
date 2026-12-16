<?php

namespace simple\blockpeek\services;

use Craft;
use craft\base\Component;
use craft\elements\User;
use craft\fields\Matrix;
use craft\helpers\App;
use craft\helpers\FileHelper;
use craft\helpers\Html;
use craft\helpers\HtmlPurifier;
use craft\helpers\StringHelper;
use craft\helpers\UrlHelper;
use craft\image\Raster;
use craft\models\EntryType;
use simple\blockpeek\errors\PreviewException;
use simple\blockpeek\models\Settings;
use simple\blockpeek\Plugin;
use simple\blockpeek\storage\FileStorage;
use simple\blockpeek\storage\LayeredStorage;
use simple\blockpeek\storage\StorageInterface;
use simple\blockpeek\storage\VolumeStorage;
use yii\helpers\Markdown;

/**
 * Matches Matrix block types (entry types) to their preview images, and saves
 * and removes images.
 *
 * Images are named after the entry type handle:
 * - `{entryType}.webp`: shared by every Matrix field that uses the entry type.
 * - `{field}/{entryType}.webp`: only for one field; wins over the shared one.
 * WebP, PNG and JPEG all work.
 */
class Previews extends Component
{
    /** In order of preference when a block type has more than one. */
    public const EXTENSIONS = ['webp', 'png', 'jpg', 'jpeg'];

    public const PERMISSION = 'block-peek:manage-images';

    private const CACHE_KEY = 'block-peek:images';
    private const HANDLE_PATTERN = '[a-zA-Z][a-zA-Z0-9_]*';
    private const UPLOAD_MIME_TYPES = ['image/webp', 'image/png', 'image/jpeg', 'image/gif'];

    private ?StorageInterface $storage = null;

    /** @var array<string, array{modified: int, size: int}>|null */
    private ?array $images = null;

    /** @var Matrix[]|null */
    private ?array $matrixFields = null;

    // Paths
    // -------------------------------------------------------------------------

    /** Whether a path is a valid image name: `{type}.{ext}` or `{field}/{type}.{ext}`. */
    public static function isValidPath(string $path): bool
    {
        $handle = self::HANDLE_PATTERN;
        $ext = implode('|', self::EXTENSIONS);
        return (bool)preg_match("/^(?:$handle\/)?$handle\.(?:$ext)$/", $path);
    }

    public static function isValidHandle(string $handle): bool
    {
        return (bool)preg_match('/^' . self::HANDLE_PATTERN . '$/', $handle);
    }

    // Storage
    // -------------------------------------------------------------------------

    public function getStorage(): StorageInterface
    {
        if ($this->storage === null) {
            $settings = Plugin::getInstance()->getSettings();
            if ($settings->storage === Settings::STORAGE_VOLUME) {
                $this->storage = $this->volumeStorage($settings->volume, $settings->volumePath);
            } else {
                $files = new FileStorage(FileHelper::normalizePath((string)App::parseEnv($settings->imagesPath)));
                $liveVolume = App::parseEnv($settings->liveVolume);
                if ($liveVolume) {
                    $volume = $this->volumeStorage($liveVolume, $settings->liveVolumePath);
                    $this->storage = new LayeredStorage($files, $volume, fn() => $this->cachedListing($volume));
                } else {
                    $this->storage = $files;
                }
            }
        }

        return $this->storage;
    }

    private function volumeStorage(?string $handle, string $subpath): VolumeStorage
    {
        $handle = (string)App::parseEnv($handle);
        return new VolumeStorage(
            $handle !== '' ? Craft::$app->getVolumes()->getVolumeByHandle($handle) : null,
            $subpath,
            $handle,
        );
    }

    /**
     * Listing a remote volume (S3 etc.) on every control panel page would be
     * slow, so it's cached until an image is uploaded or removed here.
     *
     * @return array<string, array{modified: int, size: int}>
     */
    private function cachedListing(VolumeStorage $volume): array
    {
        return Craft::$app->getCache()->getOrSet(self::CACHE_KEY, fn() => $volume->listImages(), 3600);
    }

    /**
     * Every image, keyed by path.
     *
     * @return array<string, array{modified: int, size: int, source?: string}>
     */
    public function getImages(): array
    {
        if ($this->images === null) {
            $storage = $this->getStorage();
            $this->images = $storage instanceof VolumeStorage
                ? $this->cachedListing($storage)
                : $storage->listImages();
        }

        return $this->images;
    }

    /**
     * Where an image comes from, when project images and live uploads are both
     * used: `files` (the project folder) or `volume` (uploaded on this
     * environment). Null otherwise.
     */
    public function getImageSource(string $path): ?string
    {
        $storage = $this->getStorage();
        return $storage instanceof LayeredStorage ? $storage->source($path) : null;
    }

    /** Whether removing this uploaded image brings back an image from the project folder. */
    public function restoresProjectImage(string $path): bool
    {
        $storage = $this->getStorage();
        return $storage instanceof LayeredStorage
            && $storage->source($path) === LayeredStorage::SOURCE_VOLUME
            && $storage->hasProjectImage($path);
    }

    /** Whether an image can be removed here (project images can't be on live; they can be replaced). */
    public function canDeleteImage(string $path): bool
    {
        $storage = $this->getStorage();
        return $storage instanceof LayeredStorage ? $storage->canDelete($path) : $storage->isWritable();
    }

    /** Forget cached state, after the settings or the images change. */
    public function reset(): void
    {
        $this->storage = null;
        $this->images = null;
        $this->matrixFields = null;
        Craft::$app->getCache()->delete(self::CACHE_KEY);
    }

    private function forgetImages(): void
    {
        $this->images = null;
        if ($this->storage instanceof LayeredStorage) {
            // Its own listing of the files is cached on the object
            $this->storage = null;
        }
        Craft::$app->getCache()->delete(self::CACHE_KEY);
    }

    /** The URL the control panel loads an image from. Changes when the image does, so browsers never show a stale one. */
    public function getImageUrl(string $path): string
    {
        return UrlHelper::actionUrl('block-peek/images/preview', [
            'path' => $path,
            'v' => $this->getImages()[$path]['modified'] ?? 0,
        ]);
    }

    // Matching
    // -------------------------------------------------------------------------

    /**
     * The image for a block type, or null.
     *
     * @param string[] $typeHandles the entry type's handle(s), best first
     * @return array{path: string, scope: 'field'|'shared'}|null
     */
    public function findImage(?string $fieldHandle, array $typeHandles): ?array
    {
        $images = $this->getImages();

        if ($fieldHandle) {
            foreach ($typeHandles as $type) {
                foreach (self::EXTENSIONS as $ext) {
                    if (isset($images["$fieldHandle/$type.$ext"])) {
                        return ['path' => "$fieldHandle/$type.$ext", 'scope' => 'field'];
                    }
                }
            }
        }

        foreach ($typeHandles as $type) {
            foreach (self::EXTENSIONS as $ext) {
                if (isset($images["$type.$ext"])) {
                    return ['path' => "$type.$ext", 'scope' => 'shared'];
                }
            }
        }

        return null;
    }

    /**
     * The handles an image can be named after: the handle used in the field
     * (fields can override it), then the entry type's own handle.
     *
     * @return string[]
     */
    public function typeHandles(EntryType $entryType): array
    {
        $handles = [$entryType->handle];
        $canonical = $entryType->id ? Craft::$app->getEntries()->getEntryTypeById($entryType->id) : null;
        if ($canonical && $canonical->handle !== $entryType->handle) {
            $handles[] = $canonical->handle;
        }
        return $handles;
    }

    /**
     * An entry type's description, which editors also see in Craft's
     * own entry type chips. It lives in project config, so it deploys with the site.
     */
    public static function description(EntryType $entryType): ?string
    {
        $description = trim((string)$entryType->description);
        return $description !== '' ? $description : null;
    }

    /** A description as safe HTML: Markdown (links, bold, line breaks) allowed. */
    public static function descriptionHtml(?string $description): ?string
    {
        if ($description === null) {
            return null;
        }
        return HtmlPurifier::process(Markdown::processParagraph(Html::encode($description), 'gfm-comment'));
    }

    /** Whether the user can edit block descriptions here (they're saved to the entry type, in project config). */
    public function canEditDescriptions(?User $user = null): bool
    {
        $user ??= Craft::$app->getUser()->getIdentity();
        return $user
            && $user->admin
            && Craft::$app->getConfig()->getGeneral()->allowAdminChanges;
    }

    /** Save a block type's description to its entry type. */
    public function saveDescription(int $entryTypeId, ?string $description): bool
    {
        $entriesService = Craft::$app->getEntries();
        $entryType = $entriesService->getEntryTypeById($entryTypeId);
        if (!$entryType) {
            throw new PreviewException(Craft::t('block-peek', 'That isn’t a valid block type.'));
        }

        $description = trim((string)$description);
        $entryType->description = $description !== '' ? $description : null;
        $saved = $entriesService->saveEntryType($entryType);
        $this->matrixFields = null;
        return $saved;
    }

    /** @return Matrix[] every Matrix field, including ones nested in other Matrix fields */
    public function getMatrixFields(): array
    {
        if ($this->matrixFields === null) {
            $fields = array_values(array_filter(
                Craft::$app->getFields()->getFieldsByType(Matrix::class),
                fn($field) => $field instanceof Matrix,
            ));
            usort($fields, fn(Matrix $a, Matrix $b) => strcasecmp((string)$a->name, (string)$b->name));
            $this->matrixFields = $fields;
        }

        return $this->matrixFields;
    }

    /**
     * Every block type used in a Matrix field, with its shared image and the
     * fields that use it.
     *
     * @return array<string, array{id: int|null, handle: string, name: string, handles: string[], image: array{path: string, scope: 'field'|'shared'}|null, description: string|null, descriptionHtml: string|null, icon: string|null, color: string|null, fields: array<string, string>}>
     */
    public function getBlockTypes(): array
    {
        $types = [];
        $entriesService = Craft::$app->getEntries();

        foreach ($this->getMatrixFields() as $field) {
            foreach ($field->getEntryTypes() as $entryType) {
                $handles = $this->typeHandles($entryType);
                $key = end($handles);
                if (!isset($types[$key])) {
                    // The entry type itself, not a field's override of it
                    $canonical = ($entryType->id ? $entriesService->getEntryTypeById($entryType->id) : null) ?? $entryType;
                    $description = self::description($canonical);
                    $types[$key] = [
                        'id' => $canonical->id,
                        'handle' => $key,
                        'name' => Craft::t('site', (string)$canonical->name),
                        'handles' => $handles,
                        'image' => $this->findImage(null, $handles),
                        'description' => $description,
                        'descriptionHtml' => self::descriptionHtml($description),
                        'icon' => $canonical->icon,
                        'color' => $canonical->color?->value,
                        'fields' => [],
                    ];
                }
                $types[$key]['fields'][$field->handle] = Craft::t('site', (string)$field->name);
            }
        }

        uasort($types, fn(array $a, array $b) => strcasecmp($a['name'], $b['name']));
        return $types;
    }

    /**
     * Images for one field only, with what they're for.
     *
     * @return array<string, array{field: string, fieldName: string, type: string, typeName: string}>
     */
    public function getFieldImages(): array
    {
        $fieldNames = [];
        $typeNames = [];
        foreach ($this->getMatrixFields() as $field) {
            $fieldNames[$field->handle] = Craft::t('site', (string)$field->name);
            foreach ($field->getEntryTypes() as $entryType) {
                foreach ($this->typeHandles($entryType) as $handle) {
                    $typeNames["$field->handle/$handle"] = Craft::t('site', $entryType->name);
                }
            }
        }

        $images = [];
        foreach (array_keys($this->getImages()) as $path) {
            if (!str_contains($path, '/')) {
                continue;
            }
            $key = substr($path, 0, strrpos($path, '.'));
            if (!isset($typeNames[$key])) {
                continue;
            }
            [$field, $type] = explode('/', $key);
            $images[$path] = [
                'field' => $field,
                'fieldName' => $fieldNames[$field],
                'type' => $type,
                'typeName' => $typeNames[$key],
            ];
        }

        return $images;
    }

    /**
     * Images that no block will show: a handle that changed, a block type that
     * was removed, or a duplicate in another format.
     *
     * @return string[]
     */
    public function getUnusedImages(): array
    {
        $used = [];
        foreach ($this->getMatrixFields() as $field) {
            foreach ($field->getEntryTypes() as $entryType) {
                $handles = $this->typeHandles($entryType);
                foreach ([$this->findImage($field->handle, $handles), $this->findImage(null, $handles)] as $image) {
                    if ($image) {
                        $used[$image['path']] = true;
                    }
                }
            }
        }

        return array_values(array_filter(
            array_keys($this->getImages()),
            fn(string $path) => !isset($used[$path]),
        ));
    }

    /**
     * What the control panel script needs: the image (if any) for each block
     * type in each Matrix field.
     *
     * @return array{fields: object, fieldNames: object, types: object, canManage: bool, utilityUrl: string}
     */
    public function getJsConfig(): array
    {
        $fields = [];
        $types = [];

        $fieldNames = [];

        foreach ($this->getMatrixFields() as $field) {
            $fieldNames[$field->handle] = Craft::t('site', (string)$field->name);
            foreach ($field->getEntryTypes() as $entryType) {
                $handles = $this->typeHandles($entryType);
                $label = Craft::t('site', (string)$entryType->name);
                $description = self::descriptionHtml(self::description($entryType));
                $image = $this->findImage($field->handle, $handles);
                $fields[$field->handle][$entryType->handle] = $this->jsType($label, $description, $image);

                // Fallback for fields whose handle is overridden in a field layout
                if (!isset($types[$entryType->handle])) {
                    $types[$entryType->handle] = $this->jsType($label, $description, $this->findImage(null, $handles));
                }
            }
        }

        return [
            'fields' => (object)$fields,
            'fieldNames' => (object)$fieldNames,
            'types' => (object)$types,
            'canManage' => $this->canManageImages(),
            'utilityUrl' => UrlHelper::cpUrl('utilities/block-peek'),
        ];
    }

    /**
     * @param array{path: string, scope: 'field'|'shared'}|null $image
     * @return array{label: string, description: string|null, image: string|null, path: string|null, scope: string|null, canDelete: bool, restores: bool}
     */
    private function jsType(string $label, ?string $description, ?array $image): array
    {
        return [
            'label' => $label,
            'description' => $description,
            'image' => $image ? $this->getImageUrl($image['path']) : null,
            'path' => $image['path'] ?? null,
            'scope' => $image['scope'] ?? null,
            'canDelete' => $image && $this->canDeleteImage($image['path']),
            'restores' => $image && $this->restoresProjectImage($image['path']),
        ];
    }

    // Managing images
    // -------------------------------------------------------------------------

    /** Whether the user can upload and remove images here. */
    public function canManageImages(?User $user = null): bool
    {
        $user ??= Craft::$app->getUser()->getIdentity();

        return $user
            && ($user->admin || $user->can(self::PERMISSION))
            && $this->getStorage()->isWritable();
    }

    /**
     * Save an uploaded image for a block type. It's checked, scaled down to the
     * maximum width, and converted to WebP where the server supports it.
     *
     * @param string|null $fieldHandle set to save it for that field only
     * @return string the image's path
     * @throws PreviewException if the handles or the image aren't valid
     */
    public function saveImage(string $tempFile, string $typeHandle, ?string $fieldHandle = null): string
    {
        if (!self::isValidHandle($typeHandle) || ($fieldHandle !== null && !self::isValidHandle($fieldHandle))) {
            throw new PreviewException(Craft::t('block-peek', 'That isn’t a valid block type.'));
        }

        $info = @getimagesize($tempFile);
        if (!$info || !in_array($info['mime'], self::UPLOAD_MIME_TYPES, true)) {
            throw new PreviewException(Craft::t('block-peek', 'Upload a WebP, PNG or JPEG image.'));
        }

        $imagesService = Craft::$app->getImages();
        $ext = $imagesService->getSupportsWebP() ? 'webp' : ($info['mime'] === 'image/jpeg' ? 'jpg' : 'png');
        $processed = Craft::$app->getPath()->getTempPath() . DIRECTORY_SEPARATOR . 'block-peek-' . StringHelper::randomString(12) . ".$ext";

        try {
            $image = $imagesService->loadImage($tempFile);
            $maxWidth = Plugin::getInstance()->getSettings()->maxImageWidth;
            if ($image instanceof Raster && $image->getWidth() > $maxWidth) {
                $image->scaleToFit($maxWidth, null, false);
            }
            $image->saveAs($processed);
            $contents = (string)file_get_contents($processed);
        } finally {
            if (is_file($processed)) {
                FileHelper::unlink($processed);
            }
        }

        $base = ($fieldHandle !== null ? "$fieldHandle/" : '') . $typeHandle;
        $path = "$base.$ext";
        $storage = $this->getStorage();

        // Only one image per block type: remove the same image in other formats
        foreach (self::EXTENSIONS as $otherExt) {
            if ($otherExt !== $ext && isset($this->getImages()["$base.$otherExt"]) && $this->canDeleteImage("$base.$otherExt")) {
                $storage->delete("$base.$otherExt");
            }
        }

        $storage->write($path, $contents);
        $this->forgetImages();

        return $path;
    }

    public function deleteImage(string $path): void
    {
        if (!self::isValidPath($path) || !isset($this->getImages()[$path])) {
            throw new PreviewException(Craft::t('block-peek', 'That image doesn’t exist.'));
        }
        if (!$this->canDeleteImage($path)) {
            throw new PreviewException(Craft::t('block-peek', 'This image is part of the project files, so it can’t be removed here. Upload a new one to replace it, or remove it locally and deploy.'));
        }

        $this->getStorage()->delete($path);
        $this->forgetImages();
    }
}
