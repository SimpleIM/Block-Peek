<?php

namespace simple\blockpeek\storage;

/**
 * Where preview images live. Paths are relative to the storage root and look
 * like `heroBanner.webp` (shared) or `contentBlocks/heroBanner.webp` (one field).
 */
interface StorageInterface
{
    /**
     * Every image in the storage.
     *
     * @return array<string, array{modified: int, size: int}> keyed by relative path
     */
    public function listImages(): array;

    /** The image’s contents. */
    public function read(string $path): string;

    /** The image’s path on this server, if it’s a local file, so it can be streamed. */
    public function localPath(string $path): ?string;

    /** Save an image, replacing any file at the same path. */
    public function write(string $path, string $contents): void;

    public function delete(string $path): void;

    /** Whether images can be uploaded and removed from the control panel right now. */
    public function isWritable(): bool;

    /** Why images can’t be uploaded right now, for the control panel. */
    public function notWritableReason(): ?string;

    /** Where the images are, for the control panel, e.g. `config/block-peek`. */
    public function describe(): string;
}
