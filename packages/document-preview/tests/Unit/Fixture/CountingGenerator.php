<?php

declare(strict_types=1);

namespace Phil\DocumentPreview\Tests\Unit\Fixture;

use Override;
use Phil\DocumentPreview\DocumentFormat;
use Phil\DocumentPreview\Preview\GeneratedPreview;
use Phil\DocumentPreview\Preview\PreviewGenerator;
use Phil\DocumentPreview\Preview\RenderedPage;
use Phil\DocumentPreview\Preview\ThumbnailOptions;

/**
 * A generator that counts its calls and remembers the last one, answering a two-page converted document.
 */
final class CountingGenerator implements PreviewGenerator
{
    public int $calls = 0;

    public ?string $path = null;

    public ?DocumentFormat $format = null;

    public ?ThumbnailOptions $thumbnails = null;

    #[Override]
    public function generate(string $path, DocumentFormat $format, ThumbnailOptions $thumbnails): GeneratedPreview
    {
        ++$this->calls;
        [$this->path, $this->format, $this->thumbnails] = [$path, $format, $thumbnails];

        return new GeneratedPreview(2, '%PDF-1.7', [new RenderedPage(1, Images::png(6, 8))]);
    }
}
