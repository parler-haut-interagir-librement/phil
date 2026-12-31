<?php

declare(strict_types=1);

namespace Phil\EquipmentRental;

use Phil\EquipmentRental\Exception\InvalidRental;
use Phil\Money\Money;

/**
 * Something offered for rent, made of items of the stockroom that replace one another: one item counted as a quantity
 * — forty chairs —, or several units followed one by one — three projectors, each with its serial number —, or both.
 *
 * Each rental also holds its pieces for the preparation before it and the turnaround after it: transport, cleaning,
 * checking. The pieces set aside stay in the stockroom and are not offered: spares, or pieces waiting for a repair.
 */
final readonly class Equipment
{
    /** The most items one equipment is made of. */
    public const int MAX_ITEMS = 500;

    /** The longest preparation and the longest turnaround: 30 days, in minutes. */
    public const int MAX_MINUTES = 43_200;

    public string $name;

    /** @var list<string> the identifiers of its items, each once, in the order they are taken */
    public array $items;

    /**
     * @param list<string> $items
     * @param ?Money       $deposit for one piece
     * @param ?LateFee     $lateFee for one piece
     *
     * @throws InvalidRental when a value is out of bounds, or the deposit and the late fee are in two currencies
     */
    public function __construct(
        public string $id,
        string $name,
        array $items,
        public int $preparationMinutes = 0,
        public int $turnaroundMinutes = 0,
        public int $setAside = 0,
        public ?Money $deposit = null,
        public ?LateFee $lateFee = null,
    ) {
        Field::identifier($id, 'identifier of an equipment');
        $this->name = Field::text($name, 'name of an equipment');

        foreach ($items as $item) {
            Field::identifier($item, 'item of an equipment');
        }

        $this->items = array_values(array_unique($items));

        if ([] === $items || \count($this->items) > self::MAX_ITEMS) {
            throw InvalidRental::because(\sprintf('An equipment is made of 1 to %d items.', self::MAX_ITEMS));
        }

        if ($preparationMinutes < 0 || $preparationMinutes > self::MAX_MINUTES || $turnaroundMinutes < 0 || $turnaroundMinutes > self::MAX_MINUTES) {
            throw InvalidRental::because(\sprintf('A preparation and a turnaround last from 0 to %d minutes.', self::MAX_MINUTES));
        }

        if (0 !== $setAside) {
            Field::quantity($setAside);
        }

        if ($deposit instanceof Money && !$deposit->isPositive()) {
            throw InvalidRental::because('A deposit is above zero; without one, it is null.');
        }

        if ($deposit instanceof Money && $lateFee instanceof LateFee && !$deposit->currency->equals($lateFee->amount->currency)) {
            throw InvalidRental::because('The deposit and the late fee of an equipment are in the same currency.');
        }
    }

    /**
     * The same equipment with another number of pieces set aside.
     *
     * @throws InvalidRental when the number is negative or above the bound
     */
    public function withSetAside(int $setAside): self
    {
        return new self($this->id, $this->name, $this->items, $this->preparationMinutes, $this->turnaroundMinutes, $setAside, $this->deposit, $this->lateFee);
    }
}
