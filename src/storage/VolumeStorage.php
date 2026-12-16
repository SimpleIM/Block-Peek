<?php

namespace simple\blockpeek\storage;

use Craft;
use craft\models\Volume;
use simple\blockpeek\services\Previews;
use Throwable;

/**
 * Images in a folder of an asset volume (local, S3, Servd…). They belong to
 * each environment, so they can be uploaded anywhere, including live, by
 * anyone with the “Manage preview images” permission.
 */
class VolumeStorage implements StorageInterface
{
    private readonly string $subpath;

    public function __construct(
        private readonly ?Volume $volume,
        string $subpath,
        private readonly string $volumeHandle,
    ) {
        $this->subpath = trim($subpath, '/');
    }

    public function listImages(): array
    {
        if (!$this->volume) {
            return [];
        }

        $images = [];
        try {
            foreach ($this->volume->getFileList($this->subpath, true) as $listing) {
                if ($listing->getIsDir()) {
                    continue;
                }
                $uri = ltrim($listing->getUri(), '/');
                $path = $this->subpath !== '' && str_starts_with($uri, $this->subpath . '/')
                    ? substr($uri, strlen($this->subpath) + 1)
                    : $uri;
                if (Previews::isValidPath($path)) {
                    $images[$path] = [
                        'modified' => (int)$listing->getDateModified(),
                        'size' => (int)$listing->getFileSize(),
                    ];
                }
            }
        } catch (Throwable $e) {
            // The folder doesn't exist yet, or the filesystem can't be reached
            Craft::warning("Couldn't list Block Peek images: {$e->getMessage()}", __METHOD__);
        }

        ksort($images);
        return $images;
    }

    public function read(string $path): string
    {
        return $this->requireVolume()->read($this->full($path));
    }

    public function localPath(string $path): ?string
    {
        return null;
    }

    public function write(string $path, string $contents): void
    {
        $this->requireVolume()->write($this->full($path), $contents);
    }

    public function delete(string $path): void
    {
        $this->requireVolume()->deleteFile($this->full($path));
    }

    public function isWritable(): bool
    {
        return $this->volume !== null;
    }

    public function notWritableReason(): ?string
    {
        return $this->volume
            ? null
            : Craft::t('block-peek', 'There’s no asset volume with the handle “{handle}”. Check the Block Peek settings.', ['handle' => $this->volumeHandle]);
    }

    public function describe(): string
    {
        $name = $this->volume ? Craft::t('site', $this->volume->name) : $this->volumeHandle;
        return Craft::t('block-peek', '{volume} volume', ['volume' => $name]) . ($this->subpath !== '' ? " › {$this->subpath}" : '');
    }

    private function full(string $path): string
    {
        return $this->subpath !== '' ? "{$this->subpath}/$path" : $path;
    }

    private function requireVolume(): Volume
    {
        if (!$this->volume) {
            throw new \RuntimeException((string)$this->notWritableReason());
        }
        return $this->volume;
    }
}
