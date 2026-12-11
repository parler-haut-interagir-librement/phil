<?php

declare(strict_types=1);

namespace Phil\DocumentPreview\Preview;

use Phil\DocumentPreview\DocumentFormat;
use Phil\DocumentPreview\Exception\InvalidDocument;
use Phil\DocumentPreview\Exception\PreviewFailed;

/**
 * A document's preview, made once and kept with its media: found in the store when the same file was previewed with
 * the same options, made by the generator and kept otherwise.
 *
 * Making one takes seconds: call it when the file is received, from a queue, rather than while a page is rendered.
 */
final readonly class DocumentPreviews
{
    public function __construct(
        private PreviewGenerator $generator,
        private PreviewStore $store,
        private ThumbnailOptions $thumbnails = new ThumbnailOptions(),
    ) {
    }

    /**
     * @param string $path the document, in the format FormatSniffer confirmed
     *
     * @throws InvalidDocument with a media identifier that cannot name a directory
     * @throws PreviewFailed   when the file cannot be read, converted or kept
     */
    public function preview(string $mediaId, string $path, DocumentFormat $format): StoredPreview
    {
        $key = PreviewKey::forFile($mediaId, $path, $this->thumbnails);

        return $this->store->find($key) ?? $this->store->save($key, $this->generator->generate($path, $format, $this->thumbnails));
    }

    /**
     * The preview already kept for this file, without making one: what a page renders while the queue works.
     *
     * @throws PreviewFailed when the file cannot be read, or its preview is damaged
     */
    public function kept(string $mediaId, string $path): ?StoredPreview
    {
        return $this->store->find(PreviewKey::forFile($mediaId, $path, $this->thumbnails));
    }

    /**
     * @throws PreviewFailed when the previews cannot be removed
     */
    public function forget(string $mediaId): void
    {
        $this->store->forget($mediaId);
    }
}
