<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\State;

use DateTimeImmutable;

/**
 * What the public sees at one instant, for the dated preview of an editor.
 */
final readonly class VisibilityMoment
{
    /**
     * @param string $label `embargo_before`, `embargo_after`, `expiry_before` or `expiry_after`
     */
    public function __construct(
        public string $label,
        public DateTimeImmutable $at,
        public bool $isVisible,
    ) {
    }

    public function translationKey(): string
    {
        return 'preview.'.$this->label;
    }
}
