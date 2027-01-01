<?php

declare(strict_types=1);

namespace Phil\EquipmentRental;

use Phil\EquipmentRental\Exception\InvalidRental;

/**
 * What someone wants to rent, booked all at once or not at all: one line per equipment, lines on the same equipment
 * added up, whether they were chosen one by one or come from a kit.
 */
final readonly class Selection
{
    /** The most equipments in one rental. */
    public const int MAX_LINES = 100;

    /** @var non-empty-list<RentalLine> */
    public array $lines;

    /**
     * @param iterable<RentalLine> $lines
     *
     * @throws InvalidRental when there is no line, too many, or too many pieces of an equipment
     */
    public function __construct(iterable $lines)
    {
        $merged = [];

        foreach ($lines as $line) {
            $merged[$line->equipment] = new RentalLine($line->equipment, $line->quantity + (($merged[$line->equipment] ?? null)->quantity ?? 0));

            if (\count($merged) > self::MAX_LINES) {
                throw InvalidRental::because(\sprintf('A rental has at most %d equipments.', self::MAX_LINES));
            }
        }

        if ([] === $merged) {
            throw InvalidRental::because('A rental has at least one equipment.');
        }

        $this->lines = array_values($merged);
    }

    /**
     * @throws InvalidRental when the equipment is not an identifier or the quantity is out of bounds
     */
    public static function of(string $equipment, int $quantity = 1): self
    {
        return new self([new RentalLine($equipment, $quantity)]);
    }

    /**
     * What some copies of a kit are made of.
     *
     * @throws InvalidRental when the number of copies is out of bounds
     */
    public static function ofKit(Kit $kit, int $copies = 1): self
    {
        return new self($kit->lines($copies));
    }

    /**
     * Both selections in one.
     *
     * @throws InvalidRental when there are too many lines, or too many pieces of an equipment
     */
    public function with(self $other): self
    {
        return new self([...$this->lines, ...$other->lines]);
    }

    /**
     * @return non-empty-list<string> the identifiers of its equipments, sorted: the order they are locked in
     */
    public function equipments(): array
    {
        $ids = array_map(static fn (RentalLine $line): string => $line->equipment, $this->lines);
        sort($ids, \SORT_STRING);

        return $ids;
    }

    public function equals(self $other): bool
    {
        $quantities = static function (self $selection): array {
            $byEquipment = array_column($selection->lines, 'quantity', 'equipment');
            ksort($byEquipment, \SORT_STRING);

            return $byEquipment;
        };

        return $quantities($this) === $quantities($other);
    }
}
