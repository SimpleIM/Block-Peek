<?php

namespace simple\blockpeek\storage;

use Closure;
use Craft;

/**
 * Project files plus a volume for live uploads.
 *
 * The images in the project folder are the defaults: committed to Git and
 * deployed with the site. Where the project files can't be changed (staging
 * and live, with allowAdminChanges off), uploads go to an asset volume
 * instead, and win over the project image for the same block type. Removing
 * an uploaded image brings the project image back.
 */
class LayeredStorage implements StorageInterface
{
    public const SOURCE_FILES = 'files';
    public const SOURCE_VOLUME = 'volume';

    /** @var array<string, array{modified: int, size: int, source: string}>|null */
    private ?array $images = null;

    /**
     * @param Closure(): array<string, array{modified: int, size: int}> $listVolume lists the volume (cached by the caller)
     */
    public function __construct(
        private readonly FileStorage $files,
        private readonly VolumeStorage $volume,
        private readonly Closure $listVolume,
    ) {
    }

    /**
     * @return array<string, array{modified: int, size: int, source: string}>
     */
    public function listImages(): array
    {
        if ($this->images !== null) {
            return $this->images;
        }

        $uploaded = ($this->listVolume)();
        $uploadedBases = [];
        foreach (array_keys($uploaded) as $path) {
            $uploadedBases[self::base($path)] = true;
        }

        $images = [];
        foreach ($this->files->listImages() as $path => $info) {
            // An uploaded image replaces the project image, whatever its format
            if (!isset($uploadedBases[self::base($path)])) {
                $images[$path] = $info + ['source' => self::SOURCE_FILES];
            }
        }
        foreach ($uploaded as $path => $info) {
            $images[$path] = $info + ['source' => self::SOURCE_VOLUME];
        }

        ksort($images);
        return $this->images = $images;
    }

    /** Where an image comes from: `files` or `volume`, or null if there's no such image. */
    public function source(string $path): ?string
    {
        return $this->listImages()[$path]['source'] ?? null;
    }

    /** Whether the project folder has an image for the same block type (and field), whatever its format. */
    public function hasProjectImage(string $path): bool
    {
        $base = self::base($path);
        foreach (array_keys($this->files->listImages()) as $projectPath) {
            if (self::base($projectPath) === $base) {
                return true;
            }
        }
        return false;
    }

    /** Whether an image can be removed here: uploaded images always; project images only where the project files can change. */
    public function canDelete(string $path): bool
    {
        return match ($this->source($path)) {
            self::SOURCE_VOLUME => true,
            self::SOURCE_FILES => $this->files->isWritable(),
            default => false,
        };
    }

    /** Whether new uploads go to the volume (because the project files can't change here). */
    public function uploadsToVolume(): bool
    {
        return !$this->files->isWritable();
    }

    public function read(string $path): string
    {
        return $this->layerFor($path)->read($path);
    }

    public function localPath(string $path): ?string
    {
        return $this->layerFor($path)->localPath($path);
    }

    public function write(string $path, string $contents): void
    {
        if ($this->uploadsToVolume()) {
            $this->volume->write($path, $contents);
        } else {
            $this->files->write($path, $contents);
        }
        $this->images = null;
    }

    public function delete(string $path): void
    {
        $source = $this->source($path);
        if ($source === self::SOURCE_VOLUME) {
            $this->volume->delete($path);
        } elseif ($source === self::SOURCE_FILES && $this->files->isWritable()) {
            $this->files->delete($path);
        }
        // A project image on live can't be removed, only replaced by an upload
        $this->images = null;
    }

    public function isWritable(): bool
    {
        return $this->files->isWritable() || $this->volume->isWritable();
    }

    public function notWritableReason(): ?string
    {
        if ($this->isWritable()) {
            return null;
        }
        return $this->volume->notWritableReason();
    }

    public function describe(): string
    {
        return Craft::t('block-peek', '{files}, plus uploads in the {volume}', [
            'files' => $this->files->describe(),
            'volume' => $this->volume->describe(),
        ]);
    }

    public function describeFiles(): string
    {
        return $this->files->describe();
    }

    public function describeVolume(): string
    {
        return $this->volume->describe();
    }

    private function layerFor(string $path): StorageInterface
    {
        return $this->source($path) === self::SOURCE_VOLUME ? $this->volume : $this->files;
    }

    /** `contentBlocks/heading.webp` → `contentBlocks/heading` */
    private static function base(string $path): string
    {
        $dot = strrpos($path, '.');
        return $dot === false ? $path : substr($path, 0, $dot);
    }
}
