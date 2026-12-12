<?php

declare(strict_types=1);

namespace Phil\CollabWhiteboard;

use Phil\CollabWhiteboard\Exception\InvalidWhiteboard;
use Phil\JsonCanvas\Color;
use Phil\JsonCanvas\Exception\InvalidCanvas;
use Phil\JsonCanvas\Rectangle;
use stdClass;

/**
 * A mark of ink: a freehand line or a shape, with the width of its pen and an optional color — a JSON Canvas preset or
 * hex color, the ink of the theme when null.
 */
final readonly class Stroke
{
    /**
     * @param list<Point> $points at least one; two for a shape
     *
     * @throws InvalidWhiteboard when the id is empty, the width under 1, there is no point, or a shape has other than two
     *                           points
     */
    public function __construct(
        public string $id,
        public StrokeKind $kind,
        public array $points,
        public int $width = 2,
        public ?Color $color = null,
    ) {
        if ('' === $id) {
            throw InvalidWhiteboard::because('A stroke has an id.');
        }

        if ($width < 1) {
            throw InvalidWhiteboard::because(\sprintf('The stroke "%s" is at least 1 unit wide.', $id));
        }

        if ([] === $points) {
            throw InvalidWhiteboard::because(\sprintf('The stroke "%s" has at least one point.', $id));
        }

        if ($kind->takesTwoPoints() && 2 !== \count($points)) {
            throw InvalidWhiteboard::because(\sprintf('The %s "%s" has two points.', $kind->value, $id));
        }
    }

    /**
     * Reads a stroke decoded from JSON, as an object or as an array with keys.
     *
     * @throws InvalidWhiteboard
     */
    public static function fromArray(mixed $data): self
    {
        if ($data instanceof stdClass) {
            $data = (array) $data;
        }

        if (!\is_array($data)) {
            throw InvalidWhiteboard::because('A stroke is an object.');
        }

        $id = $data['id'] ?? null;
        $kind = \is_string($data['kind'] ?? null) ? StrokeKind::tryFrom($data['kind']) : null;
        $width = $data['width'] ?? 2;
        $color = $data['color'] ?? null;
        $points = $data['points'] ?? null;

        if (!\is_string($id) || !$kind instanceof StrokeKind || !\is_int($width) || !\is_array($points) || [] === $points || !array_is_list($points)) {
            throw InvalidWhiteboard::because('A stroke has a string id, a kind among freehand, line, arrow, rectangle and ellipse, an integer width and a list of points.');
        }

        if (null !== $color && !\is_string($color)) {
            throw InvalidWhiteboard::because(\sprintf('The color of the stroke "%s" is a string.', $id));
        }

        try {
            $color = null === $color ? null : Color::fromString($color);
        } catch (InvalidCanvas $invalidCanvas) {
            throw InvalidWhiteboard::fromCanvas($invalidCanvas);
        }

        return new self($id, $kind, array_map(self::point(...), $points), $width, $color);
    }

    /**
     * @return array{id: string, kind: string, points: list<array{int, int}>, width: int, color?: string}
     */
    public function toArray(): array
    {
        $stroke = [
            'id' => $this->id,
            'kind' => $this->kind->value,
            'points' => array_map(static fn (Point $point): array => [$point->x, $point->y], $this->points),
            'width' => $this->width,
        ];

        if ($this->color instanceof Color) {
            $stroke['color'] = $this->color->value;
        }

        return $stroke;
    }

    /**
     * The smallest rectangle that holds the points; the width of the pen is left out.
     */
    public function box(): Rectangle
    {
        [$left, $top, $right, $bottom] = [\PHP_INT_MAX, \PHP_INT_MAX, \PHP_INT_MIN, \PHP_INT_MIN];

        foreach ($this->points as $point) {
            $left = min($left, $point->x);
            $top = min($top, $point->y);
            $right = max($right, $point->x);
            $bottom = max($bottom, $point->y);
        }

        return new Rectangle($left, $top, $right - $left, $bottom - $top);
    }

    public function movedBy(int $dx, int $dy): self
    {
        return new self(
            $this->id,
            $this->kind,
            array_map(static fn (Point $point): Point => $point->movedBy($dx, $dy), $this->points),
            $this->width,
            $this->color,
        );
    }

    private static function point(mixed $point): Point
    {
        if (!\is_array($point) || !array_is_list($point) || 2 !== \count($point) || !\is_int($point[0]) || !\is_int($point[1])) {
            throw InvalidWhiteboard::because('A point is a list of two integers, [x, y].');
        }

        return new Point($point[0], $point[1]);
    }
}
