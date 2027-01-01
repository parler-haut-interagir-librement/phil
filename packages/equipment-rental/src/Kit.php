<?php

declare(strict_types=1);

namespace Phil\EquipmentRental;

use Phil\EquipmentRental\Exception\InvalidRental;

/**
 * Equipments rented together under one name: a sound system with its speakers, its stands and its cables. A kit has no
 * stock of its own: there are as many as its scarcest part allows, and a part rented alone is missing from it.
 */
final readonly class Kit
{
    public string $name;

    /** What one copy is made of. */
    public Selection $parts;

    /**
     * @param iterable<RentalLine> $parts
     *
     * @throws InvalidRental when a value is out of bounds or the kit is empty
     */
    public function __construct(
        public string $id,
        string $name,
        iterable $parts,
    ) {
        Field::identifier($id, 'identifier of a kit');
        $this->name = Field::text($name, 'name of a kit');
        $this->parts = new Selection($parts);
    }

    /**
     * @return list<RentalLine> what some copies are made of
     *
     * @throws InvalidRental when the number of copies, or of pieces, is out of bounds
     */
    public function lines(int $copies = 1): array
    {
        return array_map(static fn (RentalLine $part): RentalLine => new RentalLine($part->equipment, $part->quantity * $copies), $this->parts->lines);
    }
}
