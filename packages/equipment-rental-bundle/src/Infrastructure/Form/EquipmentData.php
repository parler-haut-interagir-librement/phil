<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Infrastructure\Form;

use Phil\Money\Money;

/**
 * An equipment as its page shows it, its items by the codes of their labels.
 */
final class EquipmentData
{
    public function __construct(
        public ?string $id = null,
        public ?string $name = null,
        /** One code per line. */
        public ?string $items = null,
        public ?int $preparationMinutes = 0,
        public ?int $turnaroundMinutes = 0,
        public ?Money $deposit = null,
        public ?Money $lateAmount = null,
        public ?int $lateEvery = 1440,
        public ?int $lateGrace = 0,
        public ?Money $lateMaximum = null,
    ) {
    }
}
