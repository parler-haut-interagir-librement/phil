<?php

declare(strict_types=1);

namespace Phil\DigitalDownloads;

use Phil\PdfWatermark\Mark;

/**
 * What a valid download link delivers: one format of one file, and the mark to stamp on it when its product asks for
 * one and the format is a PDF. The application serves the bytes its storage keeps under the format's key, or, with a
 * mark, the bytes `FileContents` stamps.
 */
final readonly class Delivery
{
    public function __construct(
        public Entitlement $entitlement,
        public File $file,
        public Format $format,
        public ?Mark $mark,
    ) {
    }

    /**
     * A key to cache the delivered bytes under: the same for the same stored bytes and the same mark, another one
     * once the file is revised or for another buyer.
     */
    public function cacheKey(): string
    {
        return hash('sha256', implode("\0", [$this->format->key, $this->file->version, $this->mark->text ?? '']));
    }
}
