<?php

declare(strict_types=1);

namespace Phil\DocumentPreview\Preview;

use Phil\DocumentPreview\Exception\PreviewFailed;

/**
 * Where previews are kept with their media, so each is made once: FilesystemPreviewStore, or InMemoryPreviewStore in
 * tests.
 */
interface PreviewStore
{
    /**
     * @throws PreviewFailed when a kept preview is damaged
     */
    public function find(PreviewKey $key): ?StoredPreview;

    /**
     * Keeps a preview whole or not at all; a preview kept meanwhile under the same key is returned instead.
     *
     * @throws PreviewFailed when the preview cannot be written
     */
    public function save(PreviewKey $key, GeneratedPreview $preview): StoredPreview;

    /**
     * The bytes of a file of a kept preview.
     *
     * @throws PreviewFailed when there is no such preview, or no such file in it
     */
    public function read(PreviewKey $key, string $name): string;

    /**
     * Forgets every preview of a media, to be called when the media is deleted.
     *
     * @throws PreviewFailed when they cannot be removed
     */
    public function forget(string $mediaId): void;
}
