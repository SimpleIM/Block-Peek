<?php

namespace simple\blockpeek\models;

use Craft;
use craft\base\Model;

/**
 * Block Peek settings. Change them in Settings → Plugins → Block Peek, or
 * override them per project in config/block-peek.php, for example:
 *
 *     return [
 *         'storage' => 'volume',
 *         'volume' => 'images',
 *     ];
 */
class Settings extends Model
{
    public const STORAGE_FILES = 'files';
    public const STORAGE_VOLUME = 'volume';

    /** Turn the previews off without uninstalling the plugin. */
    public bool $enabled = true;

    /**
     * Where the images live:
     * - `files`: a folder in the project, committed to Git and deployed with it.
     *   Images can be uploaded where admin changes are allowed (locally), and
     *   on staging and live too if a live uploads volume is set.
     * - `volume`: a folder in an asset volume. Images can be uploaded on any
     *   environment by people with the “Manage preview images” permission.
     *
     * @phpstan-var self::STORAGE_*
     */
    public string $storage = self::STORAGE_FILES;

    /** The project folder for `files` storage, as a path or alias. */
    public string $imagesPath = '@config/block-peek';

    /** The asset volume handle for `volume` storage. */
    public ?string $volume = null;

    /** The folder inside the volume for `volume` storage. */
    public string $volumePath = 'block-peek';

    /**
     * For `files` storage: an asset volume for images uploaded where the
     * project files can't change (staging and live). They win over the project
     * image for the same block type. Leave empty to only allow uploads locally.
     */
    public ?string $liveVolume = null;

    /** The folder inside the live uploads volume. */
    public string $liveVolumePath = 'block-peek';

    /**
     * Uploaded images wider than this are scaled down. 960 px is twice the
     * preview’s width, so previews stay sharp on retina screens.
     */
    public int $maxImageWidth = 960;

    /**
     * @return array<int, array<int|string, mixed>>
     */
    protected function defineRules(): array
    {
        return [
            [['storage'], 'in', 'range' => [self::STORAGE_FILES, self::STORAGE_VOLUME]],
            [['imagesPath'], 'required', 'when' => fn() => $this->storage === self::STORAGE_FILES],
            [['volume'], 'required', 'when' => fn() => $this->storage === self::STORAGE_VOLUME],
            [['imagesPath', 'volume', 'volumePath', 'liveVolume', 'liveVolumePath'], 'string'],
            [['volumePath', 'liveVolumePath'], 'match', 'pattern' => '/^[\w\-\/]*$/', 'message' => Craft::t('block-peek', 'Use letters, numbers, dashes, underscores and slashes only.')],
            [['maxImageWidth'], 'integer', 'min' => 200, 'max' => 4000],
            [['enabled'], 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributeLabels(): array
    {
        return [
            'enabled' => Craft::t('block-peek', 'Show previews'),
            'storage' => Craft::t('block-peek', 'Image storage'),
            'imagesPath' => Craft::t('block-peek', 'Project folder'),
            'volume' => Craft::t('block-peek', 'Volume'),
            'volumePath' => Craft::t('block-peek', 'Folder in the volume'),
            'liveVolume' => Craft::t('block-peek', 'Live uploads volume'),
            'liveVolumePath' => Craft::t('block-peek', 'Folder in the live uploads volume'),
            'maxImageWidth' => Craft::t('block-peek', 'Maximum image width'),
        ];
    }
}
