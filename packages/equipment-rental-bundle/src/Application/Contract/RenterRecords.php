<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Application\Contract;

/**
 * What the rentals keep of a person, and how it goes. `HolderErasure` decides when.
 */
interface RenterRecords
{
    /**
     * Marks every rental of a person as to be forgotten: each is once it is closed and settled.
     */
    public function markForgotten(string $holder): void;

    /**
     * The rentals marked, closed and settled, at most `$limit`.
     *
     * @return list<string> their identifiers
     */
    public function ready(int $limit): array;

    /**
     * How many rentals marked still keep the person.
     */
    public function waiting(string $holder): int;

    /**
     * Forgets the person of a rental, its references, its notes and its photos. The pieces and the dates stay, since a
     * turnaround may still be running. A rental that is not marked, or not settled, is left as it is.
     *
     * @return ?list<string> the identifiers of the photos it had; null when it was left as it is
     */
    public function forget(string $rental): ?array;
}
