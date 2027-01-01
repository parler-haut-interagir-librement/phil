<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Infrastructure\Form;

use DateTimeImmutable;

/**
 * What the form of a new rental gives.
 */
final class RentalData
{
    public function __construct(
        /** @var array<array-key, LineData> */
        public array $lines = [],
        public ?DateTimeImmutable $start = null,
        public ?DateTimeImmutable $end = null,
        public ?string $holder = null,
        public ?string $reference = null,
        /** Whether the pieces are only held for a while. */
        public bool $hold = false,
    ) {
    }
}
