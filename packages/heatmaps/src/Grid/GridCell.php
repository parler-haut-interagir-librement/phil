<?php

declare(strict_types=1);

namespace Phil\Heatmaps\Grid;

use Phil\Heatmaps\Exception\InvalidHeatmapValue;
use Phil\Heatmaps\Point;
use Stringable;

/**
 * A square of the page in a hierarchical grid: level 0 is the whole page, and each level splits every cell of the one
 * above into four, so that level `n` has 2ⁿ columns and 2ⁿ rows.
 *
 * The hierarchy is what lets a map coarsen: a cell too few page views reach is shown merged into its parent.
 */
final readonly class GridCell implements Stringable
{
    public const int FINEST_LEVEL = 8;

    private function __construct(
        public int $level,
        public int $column,
        public int $row,
    ) {
    }

    public static function of(int $level, int $column, int $row): self
    {
        if ($level < 0 || $level > self::FINEST_LEVEL) {
            throw InvalidHeatmapValue::because(\sprintf('A grid level is from 0 to %d; %d was given.', self::FINEST_LEVEL, $level));
        }

        $side = 1 << $level;

        if ($column < 0 || $column >= $side || $row < 0 || $row >= $side) {
            throw InvalidHeatmapValue::because(\sprintf('Level %d has columns and rows from 0 to %d; (%d, %d) was given.', $level, $side - 1, $column, $row));
        }

        return new self($level, $column, $row);
    }

    public static function page(): self
    {
        return new self(0, 0, 0);
    }

    /**
     * The cell of a level a point falls in; a point on the right or bottom edge of the page falls in the last cell.
     */
    public static function containing(Point $point, int $level): self
    {
        $side = 1 << $level;

        return self::of($level, min($side - 1, (int) floor($point->x * $side)), min($side - 1, (int) floor($point->y * $side)));
    }

    /**
     * To read back a stored cell, in the `level/column/row` form of {@see self::toString()}.
     */
    public static function fromString(string $value): self
    {
        if (1 !== preg_match('#^(?<level>0|[1-9]\d{0,2})/(?<column>0|[1-9]\d{0,2})/(?<row>0|[1-9]\d{0,2})$#D', $value, $parts)) {
            throw InvalidHeatmapValue::because(\sprintf('"%s" is not a grid cell in level/column/row form.', $value));
        }

        return self::of((int) $parts['level'], (int) $parts['column'], (int) $parts['row']);
    }

    /**
     * @return list<self> the four cells of the level below, in reading order
     */
    public function children(): array
    {
        if (self::FINEST_LEVEL === $this->level) {
            throw InvalidHeatmapValue::because(\sprintf('A cell of level %d, the finest, has no children.', self::FINEST_LEVEL));
        }

        $level = $this->level + 1;
        $column = $this->column * 2;
        $row = $this->row * 2;

        return [
            new self($level, $column, $row),
            new self($level, $column + 1, $row),
            new self($level, $column, $row + 1),
            new self($level, $column + 1, $row + 1),
        ];
    }

    /**
     * The side of the cell, as a fraction of the page.
     */
    public function size(): float
    {
        return 1 / (1 << $this->level);
    }

    public function left(): float
    {
        return $this->column * $this->size();
    }

    public function top(): float
    {
        return $this->row * $this->size();
    }

    public function toString(): string
    {
        return $this->level.'/'.$this->column.'/'.$this->row;
    }

    public function __toString(): string
    {
        return $this->toString();
    }
}
