<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Infrastructure\Http;

use Phil\EquipmentRental\EquipmentCatalog;
use Phil\EquipmentRental\Exception\InvalidRental;
use Phil\EquipmentRental\Exception\UnknownRental;
use Phil\EquipmentRental\RentalLine;
use Phil\EquipmentRental\Selection;
use Phil\EquipmentRentalBundle\Application\Contract\RentalDirectory;
use Phil\EquipmentRentalBundle\Infrastructure\Form\LineData;

/**
 * What the lists of the forms offer, and what the lines chosen come to. An equipment and a kit may have the same
 * identifier: a prefix tells them apart.
 */
final readonly class Offer
{
    /** The equipments, and the kits, a list shows at most. */
    public const int MAX_CHOICES = 1000;

    private const string EQUIPMENT = 'equipment/';

    private const string KIT = 'kit/';

    public function __construct(
        private RentalDirectory $directory,
        private EquipmentCatalog $catalog,
    ) {
    }

    /**
     * @return array<string, string> the names by the value of their choice, the kits first
     */
    public function all(): array
    {
        $kits = [];

        foreach ($this->directory->kits(self::MAX_CHOICES) as $kit) {
            $kits[self::KIT.$kit->id] = $kit->name;
        }

        return $kits + $this->equipments();
    }

    /**
     * @return array<string, string> the names by the value of their choice
     */
    public function equipments(): array
    {
        $equipments = [];

        foreach ($this->directory->equipments(self::MAX_CHOICES) as $equipment) {
            $equipments[self::EQUIPMENT.$equipment->id] = $equipment->name;
        }

        return $equipments;
    }

    /**
     * The lines filled in, each kit replaced by its equipments.
     *
     * @param array<array-key, LineData> $lines
     *
     * @throws InvalidRental when no line is filled in, or a quantity is out of bounds
     * @throws UnknownRental when a kit does not exist
     */
    public function selection(array $lines): Selection
    {
        $rented = [];

        foreach ($lines as $line) {
            if (null === $line->offer) {
                continue;
            }

            [$kind, $id] = explode('/', $line->offer, 2) + [1 => ''];
            $quantity = $line->quantity ?? 1;

            if (self::KIT !== $kind.'/') {
                $rented[] = new RentalLine($id, $quantity);

                continue;
            }

            array_push($rented, ...$this->catalog->kit($id)->lines($quantity));
        }

        return new Selection($rented);
    }

    /**
     * @param list<RentalLine> $lines
     *
     * @return list<LineData>
     */
    public static function lines(array $lines): array
    {
        return array_map(static fn (RentalLine $line): LineData => new LineData(self::EQUIPMENT.$line->equipment, $line->quantity), $lines);
    }

    /**
     * Adds empty lines to those filled in.
     *
     * @param array<array-key, LineData> $lines
     *
     * @return list<LineData>
     */
    public static function withEmptyLines(array $lines, int $empty = 5): array
    {
        $lines = array_values($lines);

        for ($line = 0; $line < $empty && \count($lines) < Selection::MAX_LINES; ++$line) {
            $lines[] = new LineData();
        }

        return $lines;
    }
}
