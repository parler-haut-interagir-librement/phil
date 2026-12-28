<?php

declare(strict_types=1);

namespace Phil\LivePreviewBundle\Infrastructure\Twig;

use Override;
use Phil\LivePreviewBundle\Application\PreviewMarkers;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * `live_preview_panel()` for the page of the form; `preview_field()`, `preview_block()` and `is_live_preview()` for the
 * templates of the content.
 */
final class LivePreviewExtension extends AbstractExtension
{
    public function __construct(private readonly PreviewMarkers $markers)
    {
    }

    #[Override]
    public function getFunctions(): array
    {
        return [
            new TwigFunction('live_preview_panel', [PreviewPanel::class, 'render'], ['needs_environment' => true, 'is_safe' => ['html']]),
            new TwigFunction('preview_field', $this->markers->field(...), ['is_safe' => ['html']]),
            new TwigFunction('preview_block', $this->markers->block(...), ['is_safe' => ['html']]),
            new TwigFunction('is_live_preview', $this->markers->isActive(...)),
        ];
    }
}
