<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Tests\Functional\App;

use Twig\Attribute\AsTwigFilter;

/**
 * What phil/markup-bundle and phil/highlight-bundle give the pages of the showcase, reduced to a trace of the call.
 */
final readonly class ShowcaseFilters
{
    #[AsTwigFilter(name: 'markup_html', isSafe: ['html'])]
    public function markup(string $source, ?string $format = null): string
    {
        return '<p data-format="'.$format.'">'.htmlspecialchars($source, \ENT_QUOTES).'</p>';
    }

    #[AsTwigFilter(name: 'highlight', isSafe: ['html'])]
    public function highlight(string $code, string $language): string
    {
        return '<span class="hl-'.$language.'">'.htmlspecialchars($code, \ENT_QUOTES).'</span>';
    }
}
