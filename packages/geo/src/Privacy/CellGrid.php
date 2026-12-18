<?php

declare(strict_types=1);

namespace Phil\Geo\Privacy;

use Phil\Geo\Coordinates;
use Phil\Geo\Distance;
use Phil\Geo\Exception\InvalidCoordinates;

/**
 * A fixed grid of cells about as many meters high and wide, rows from the equator and columns from the prime meridian,
 * so that a position always falls in the same cell: `blur()` gives the middle of that cell in place of the position.
 *
 * The grid is fixed rather than random: noise added to each answer averages out over repeated requests, a fixed cell
 * does not. A column's width follows the latitude of its row, so cells keep their size away from the equator; above
 * about 89.4° they stop narrowing.
 */
final readonly class CellGrid
{
    public const float MIN_METERS = 10.0;

    public const float MAX_METERS = 1_000_000.0;

    /** Meters in one degree of latitude, and of longitude at the equator. */
    private const float METERS_PER_DEGREE = 111_320.0;

    /** The westmost longitude a corner takes: -180 is the same meridian as 180, which a rectangle reads as the east. */
    private const float WEST = -179.9999999;

    /** The cosine below which columns stop narrowing, near the poles. */
    private const float MIN_COSINE = 0.01;

    private function __construct(
        public Distance $side,
    ) {
    }

    /**
     * @throws InvalidCoordinates when the side is under 10 meters or over 1,000 kilometers
     */
    public static function of(Distance $side): self
    {
        if ($side->meters < self::MIN_METERS || $side->meters > self::MAX_METERS) {
            throw InvalidCoordinates::cell($side->meters, self::MIN_METERS, self::MAX_METERS);
        }

        return new self($side);
    }

    public function cellOf(Coordinates $position): Cell
    {
        $row = (int) floor($position->latitude / $this->latitudeStep());

        return new Cell($row, (int) floor($position->longitude / $this->longitudeStep($row)));
    }

    /**
     * The corners of a cell, south-west then north-east, clamped to the latitudes and longitudes that exist.
     *
     * @return array{Coordinates, Coordinates}
     */
    public function bounds(Cell $cell): array
    {
        $height = $this->latitudeStep();
        $width = $this->longitudeStep($cell->row);

        return [
            Coordinates::of(max(-90.0, $cell->row * $height), max(self::WEST, $cell->column * $width)),
            Coordinates::of(min(90.0, ($cell->row + 1) * $height), min(180.0, ($cell->column + 1) * $width)),
        ];
    }

    /**
     * The middle of a cell, which stands for every position in it.
     */
    public function center(Cell $cell): Coordinates
    {
        [$southWest, $northEast] = $this->bounds($cell);

        return Coordinates::of(($southWest->latitude + $northEast->latitude) / 2, ($southWest->longitude + $northEast->longitude) / 2);
    }

    /**
     * The middle of the cell a position falls in: the same for every position of the cell.
     */
    public function blur(Coordinates $position): Coordinates
    {
        return $this->center($this->cellOf($position));
    }

    private function latitudeStep(): float
    {
        return $this->side->meters / self::METERS_PER_DEGREE;
    }

    private function longitudeStep(int $row): float
    {
        $middle = ($row + 0.5) * $this->latitudeStep();

        return $this->side->meters / (self::METERS_PER_DEGREE * max(self::MIN_COSINE, cos(deg2rad(min(90.0, max(-90.0, $middle))))));
    }
}
