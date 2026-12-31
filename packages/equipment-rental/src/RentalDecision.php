<?php

declare(strict_types=1);

namespace Phil\EquipmentRental;

use Phil\Reservation\ViolationCode;

/**
 * Whether a rental can be booked: every reason it is refused, none when it is accepted.
 */
final readonly class RentalDecision
{
    /**
     * @param list<RentalRefusal> $refusals
     */
    public function __construct(
        public array $refusals = [],
    ) {
    }

    public function allowed(): bool
    {
        return [] === $this->refusals;
    }

    public function has(ViolationCode $code): bool
    {
        return array_any($this->refusals, static fn (RentalRefusal $refusal): bool => $code === $refusal->violation->code);
    }

    /**
     * The reasons that concern one equipment.
     *
     * @return list<RentalRefusal>
     */
    public function of(string $equipment): array
    {
        return array_values(array_filter($this->refusals, static fn (RentalRefusal $refusal): bool => $equipment === $refusal->equipment));
    }
}
