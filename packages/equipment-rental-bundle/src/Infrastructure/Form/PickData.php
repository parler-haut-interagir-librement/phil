<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Infrastructure\Form;

/**
 * A piece chosen at the counter, by the code of its label.
 */
final class PickData
{
    public function __construct(
        public ?string $code = null,
        public ?int $quantity = 1,
        public ?string $note = null,
    ) {
    }
}
