<?php

namespace simple\blockpeek\storage;

use Craft;
use craft\helpers\FileHelper;
use simple\blockpeek\services\Previews;

/**
 * Images in a folder of the project (config/block-peek/ by default), committed
 * to Git and deployed with the site, like project config.
 *
 * Uploads are only allowed where admin changes are (allowAdminChanges), so
 * images are added locally, committed, and deployed: never edited on live.
 */
class FileStorage implements StorageInterface
{
    public function __construct(
        private readonly string $dir,
    ) {
    }

    public function listImages(): array
    {
        if (!is_dir($this->dir)) {
            return [];
        }

        $images = [];
        $files = FileHelper::findFiles($this->dir, [
            'only' => array_map(fn(string $ext) => "*.$ext", Previews::EXTENSIONS),
        ]);

        foreach ($files as $file) {
            $path = str_replace(DIRECTORY_SEPARATOR, '/', substr($file, strlen($this->dir) + 1));
            if (Previews::isValidPath($path)) {
                $images[$path] = [
                    'modified' => (int)filemtime($file),
                    'size' => (int)filesize($file),
                ];
            }
        }

        ksort($images);
        return $images;
    }

    public function read(string $path): string
    {
        return (string)file_get_contents($this->absolute($path));
    }

    public function localPath(string $path): ?string
    {
        $file = $this->absolute($path);
        return is_file($file) ? $file : null;
    }

    public function write(string $path, string $contents): void
    {
        FileHelper::writeToFile($this->absolute($path), $contents);
    }

    public function delete(string $path): void
    {
        $file = $this->absolute($path);
        if (is_file($file)) {
            FileHelper::unlink($file);
        }

        // Tidy up an empty field folder
        $dir = dirname($file);
        if ($dir !== $this->dir && is_dir($dir) && FileHelper::isDirectoryEmpty($dir)) {
            FileHelper::removeDirectory($dir);
        }
    }

    public function isWritable(): bool
    {
        return $this->notWritableReason() === null;
    }

    public function notWritableReason(): ?string
    {
        if (!Craft::$app->getConfig()->getGeneral()->allowAdminChanges) {
            return Craft::t('block-peek', 'Preview images are part of the project files, so they can only be changed where admin changes are allowed. Add them locally, commit them and deploy.');
        }

        // The folder, or the closest folder above it that exists, must be writable
        $dir = $this->dir;
        while (!is_dir($dir) && dirname($dir) !== $dir) {
            $dir = dirname($dir);
        }
        if (!is_writable($dir)) {
            return Craft::t('block-peek', 'The {path} folder isn’t writable.', ['path' => $this->describe()]);
        }

        return null;
    }

    public function describe(): string
    {
        $root = FileHelper::normalizePath(Craft::getAlias('@root'));
        return str_starts_with($this->dir, $root . DIRECTORY_SEPARATOR)
            ? str_replace(DIRECTORY_SEPARATOR, '/', substr($this->dir, strlen($root) + 1))
            : $this->dir;
    }

    private function absolute(string $path): string
    {
        return $this->dir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
    }
}
