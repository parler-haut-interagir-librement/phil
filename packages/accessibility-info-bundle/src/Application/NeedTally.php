<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfoBundle\Application;

use Phil\AccessibilityInfo\Feature;
use Phil\AccessibilityInfo\View\Answer;

/**
 * How many participants declared needing a feature, and what the information says of it.
 */
final readonly class NeedTally
{
    public function __construct(
        public Feature $feature,
        public int $participants,
        public Answer $answer,
    ) {
    }

    /**
     * Nothing in the information offers the feature: the organisers have to find a way, or tell the participants.
     */
    public function isUnmet(): bool
    {
        return !$this->answer->isOffered();
    }
}
