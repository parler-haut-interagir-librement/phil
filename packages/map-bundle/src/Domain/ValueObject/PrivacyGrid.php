<?php

declare(strict_types=1);

namespace Phil\MapBundle\Domain\ValueObject;

use Phil\Geo\Coordinates;
use Phil\Geo\Distance;
use Phil\Geo\Privacy\Cell;
use Phil\Geo\Privacy\CellGrid;
use Phil\MapBundle\Domain\Exception\InvalidMap;

/**
 * The fixed grid of the neighbourhood layer, phil/geo's `CellGrid`: cells about as many metres high and wide, so that a
 * position always falls in the same cell. A position is only ever shown as its cell, and a cell only when it holds at
 * least the minimum of positions.
 */
final readonly class PrivacyGrid
{
    public const int MIN_METRES = 100;

    public const int MAX_METRES = 50_000;

    public const int MAX_MINIMUM = 1000;

    private CellGrid $grid;

    private function __construct(
        public int $metres,
        public int $minimum,
    ) {
        $this->grid = CellGrid::of(Distance::meters($metres));
    }

    /**
     * @param int $metres  the side of a cell, from 100 m to 50 km
     * @param int $minimum the fewest positions a cell holds to be shown, from 1 to 1000
     *
     * @throws InvalidMap when a value is out of its bounds
     */
    public static function of(int $metres = 1000, int $minimum = 3): self
    {
        if ($metres < self::MIN_METRES || $metres > self::MAX_METRES) {
            throw InvalidMap::because(\sprintf('A cell of the grid is %d to %d metres wide, not %d.', self::MIN_METRES, self::MAX_METRES, $metres));
        }

        if ($minimum < 1 || $minimum > self::MAX_MINIMUM) {
            throw InvalidMap::because(\sprintf('A cell is shown with 1 to %d positions at least, not %d.', self::MAX_MINIMUM, $minimum));
        }

        return new self($metres, $minimum);
    }

    /**
     * The cell a position falls in.
     */
    public function cellOf(Coordinates $position): GridCell
    {
        $cell = $this->grid->cellOf($position);

        return new GridCell($cell->row, $cell->column);
    }

    /**
     * The corners of a cell, south-west then north-east, clamped to the latitudes and longitudes that exist.
     *
     * @return array{Coordinates, Coordinates}
     */
    public function bounds(GridCell $cell): array
    {
        return $this->grid->bounds(new Cell($cell->row, $cell->column));
    }

    /**
     * The middle of a cell, which stands for every position in it.
     */
    public function center(GridCell $cell): Coordinates
    {
        return $this->grid->center(new Cell($cell->row, $cell->column));
    }
}
