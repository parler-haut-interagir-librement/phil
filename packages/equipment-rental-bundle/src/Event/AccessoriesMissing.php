<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Event;

/**
 * A room is reserved without its accessories: someone else took them, or their span is over. The staff finds others.
 */
final readonly class AccessoriesMissing
{
    /**
     * @param string $reference the reservation of the room
     */
    public function __construct(
        public string $reference,
    ) {
    }
}
