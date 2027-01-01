<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Infrastructure\Form;

/**
 * How the pieces of an item came back.
 */
final class CountData
{
    public function __construct(
        public ?int $good = 0,
        public ?int $damaged = 0,
        public ?int $lost = 0,
        public ?string $note = null,
    ) {
    }
}
