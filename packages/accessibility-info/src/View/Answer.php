<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfo\View;

use Phil\AccessibilityInfo\Availability;
use Phil\AccessibilityInfo\Feature;
use Phil\AccessibilityInfo\Offer;

/**
 * What the information says about one need a visitor named: offered, to ask for, or not offered.
 */
final readonly class Answer
{
    public function __construct(
        public Feature $need,
        public ?Offer $offer,
    ) {
    }

    public function isOffered(): bool
    {
        return $this->offer instanceof Offer;
    }

    /**
     * A support to arrange with the contact before the visit: CAN-ASC-5.2.1 (clause 10) asks that it be agreed with the
     * person and cost them nothing.
     */
    public function needsArranging(): bool
    {
        return Availability::OnRequest === $this->offer?->availability;
    }
}
