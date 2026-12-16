<?php

declare(strict_types=1);

namespace Phil\LodgingBundle\Domain\ValueObject;

use Phil\LodgingBundle\Domain\UnplacedReason;

/**
 * A guest a plan left without a bed, and why.
 */
final readonly class UnplacedGuest
{
    public function __construct(
        public string $guest,
        public UnplacedReason $reason,
    ) {
    }
}
