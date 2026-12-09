<?php

declare(strict_types=1);

namespace Phil\DigitalDownloads;

use Phil\DigitalDownloads\Contract\FileReader;
use Phil\PdfWatermark\Exception\UnreadablePdf;
use Phil\PdfWatermark\Mark;
use Phil\PdfWatermark\Watermarker;

/**
 * The bytes a delivery serves: the stored bytes, stamped with the delivery's mark when it has one. Stamping reads the
 * whole file in memory; the application caches the result under `Delivery::cacheKey()`, and serves a file without a
 * mark straight from its storage instead, by `BinaryFileResponse` or `X-Sendfile`.
 */
final readonly class FileContents
{
    public function __construct(
        private FileReader $reader,
        private Watermarker $watermarker = new Watermarker(),
    ) {
    }

    /**
     * @throws UnreadablePdf when the delivery has a mark and its file is a PDF the watermarker cannot stamp
     */
    public function of(Delivery $delivery): string
    {
        $bytes = $this->reader->read($delivery->format->key);

        return $delivery->mark instanceof Mark ? $this->watermarker->stamp($bytes, $delivery->mark) : $bytes;
    }
}
