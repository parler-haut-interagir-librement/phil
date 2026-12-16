<?php

declare(strict_types=1);

namespace Phil\LodgingBundle\Domain\ValueObject;

use Phil\LodgingBundle\Domain\LodgingNeed;

/**
 * A line of the list the lodging coordinator sees: the rooming line, the needs the room must meet, and whether the
 * guests who asked each other sleep in the same room. Who asked whom stays out of it.
 */
final readonly class CoordinatorRow
{
    /**
     * @param list<LodgingNeed> $needs
     * @param bool|null         $together null when the guest and nobody else asked each other
     */
    public function __construct(
        public RoomingRow $row,
        public array $needs,
        public ?bool $together,
    ) {
    }
}
