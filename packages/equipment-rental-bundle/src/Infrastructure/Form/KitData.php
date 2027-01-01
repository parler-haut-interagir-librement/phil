<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Infrastructure\Form;

/**
 * A kit as its page shows it.
 */
final class KitData
{
    public function __construct(
        public ?string $id = null,
        public ?string $name = null,
        /** @var array<array-key, LineData> */
        public array $lines = [],
    ) {
    }
}
