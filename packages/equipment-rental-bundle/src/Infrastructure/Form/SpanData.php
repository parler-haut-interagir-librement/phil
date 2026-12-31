<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Infrastructure\Form;

use DateTimeImmutable;

/**
 * The span of a rental, being moved.
 */
final class SpanData
{
    public function __construct(
        public ?DateTimeImmutable $start = null,
        public ?DateTimeImmutable $end = null,
    ) {
    }
}
