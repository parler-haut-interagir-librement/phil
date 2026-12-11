<?php

declare(strict_types=1);

namespace Phil\DocumentPreview\Preview;

use Phil\DocumentPreview\DocumentFormat;
use Phil\DocumentPreview\Exception\PreviewFailed;

/**
 * Converts a document to PDF when it is not one, and draws its first pages; GotenbergPreviewGenerator is the one this
 * package ships.
 */
interface PreviewGenerator
{
    /**
     * @param string $path the document, in the format FormatSniffer confirmed
     *
     * @throws PreviewFailed when the document cannot be converted or drawn
     */
    public function generate(string $path, DocumentFormat $format, ThumbnailOptions $thumbnails): GeneratedPreview;
}
