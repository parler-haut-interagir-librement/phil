<?php

declare(strict_types=1);

namespace Phil\ThemeBuilder;

use Phil\UxCss\Contrast\ContrastRule;

/**
 * A background an editor may give a card: a colour the theme names, and the contrast of the text on it.
 */
final readonly class BackgroundChoice
{
    /**
     * @param string $name       what to keep with the content: `surface`, `brand-quiet`, `brand-loud`…
     * @param string $background the property that gives the background
     * @param string $text       the property that gives the text
     * @param float  $ratio      the lower of the ratios of the two schemes
     */
    public function __construct(
        public string $name,
        public string $background,
        public string $text,
        public float $ratio,
    ) {
    }

    public function isReadable(): bool
    {
        return $this->ratio >= ContrastRule::TEXT;
    }

    /**
     * The declarations of the class or the attribute that stands for this choice in the stylesheet of a site.
     */
    public function css(): string
    {
        return \sprintf('background-color: var(%s); color: var(%s);', $this->background, $this->text);
    }
}
