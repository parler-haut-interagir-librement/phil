<?php

declare(strict_types=1);

namespace Phil\LodgingBundle\Domain\ValueObject;

use Phil\LodgingBundle\Domain\BedRefusal;

/**
 * Whether a guest may have a bed: every reason it is refused, and the guests in it on the guest's nights.
 */
final readonly class BedCheck
{
    /**
     * @param list<BedRefusal>       $refusals
     * @param list<non-empty-string> $conflicts the guests in the bed on one of the nights
     */
    public function __construct(
        public array $refusals = [],
        public array $conflicts = [],
    ) {
    }

    public function allowed(): bool
    {
        return [] === $this->refusals;
    }

    public function has(BedRefusal $refusal): bool
    {
        return \in_array($refusal, $this->refusals, true);
    }
}
