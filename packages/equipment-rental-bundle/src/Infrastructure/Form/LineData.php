<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Infrastructure\Form;

/**
 * A line of a form: how many of an equipment, or of a kit.
 */
final class LineData
{
    public function __construct(
        /** The equipment or the kit, as `Offer` names it. */
        public ?string $offer = null,
        public ?int $quantity = 1,
    ) {
    }
}
