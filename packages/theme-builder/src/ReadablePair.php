<?php

declare(strict_types=1);

namespace Phil\ThemeBuilder;

use Phil\UxCss\Contrast\ContrastRule;

/**
 * Two tones of a palette that may be put one on the other, either way round.
 */
final readonly class ReadablePair
{
    /**
     * @param string $lighter the property of the lighter tone
     * @param string $darker  the property of the darker tone
     */
    public function __construct(
        public string $lighter,
        public string $darker,
        public float $ratio,
    ) {
    }

    /**
     * Whether the pair is good for text of any size; if not, for large text, borders and icons only.
     */
    public function isForText(): bool
    {
        return $this->ratio >= ContrastRule::TEXT;
    }
}
