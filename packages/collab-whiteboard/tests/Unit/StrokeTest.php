<?php

declare(strict_types=1);

namespace Phil\CollabWhiteboard\Tests\Unit;

use Phil\CollabWhiteboard\Exception\InvalidWhiteboard;
use Phil\CollabWhiteboard\Point;
use Phil\CollabWhiteboard\Stroke;
use Phil\CollabWhiteboard\StrokeKind;
use Phil\JsonCanvas\Color;
use Phil\JsonCanvas\Rectangle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Stroke::class)]
#[CoversClass(StrokeKind::class)]
#[CoversClass(Point::class)]
#[CoversClass(InvalidWhiteboard::class)]
final class StrokeTest extends TestCase
{
    public function testItReadsAndWritesAStroke(): void
    {
        $data = ['id' => 's', 'kind' => 'arrow', 'points' => [[1, 2], [-3, 4]], 'width' => 5, 'color' => '#abc'];
        $stroke = Stroke::fromArray($data);

        self::assertSame('s', $stroke->id);
        self::assertSame(StrokeKind::Arrow, $stroke->kind);
        self::assertEquals([new Point(1, 2), new Point(-3, 4)], $stroke->points);
        self::assertSame(5, $stroke->width);
        self::assertSame('#abc', $stroke->color?->value);
        self::assertSame($data, $stroke->toArray());
    }

    public function testItReadsAnObjectWithTheDefaultWidthAndNoColor(): void
    {
        $stroke = Stroke::fromArray((object) ['id' => 's', 'kind' => 'freehand', 'points' => [[1, 2]]]);

        self::assertSame(2, $stroke->width);
        self::assertNull($stroke->color);
        self::assertSame(['id' => 's', 'kind' => 'freehand', 'points' => [[1, 2]], 'width' => 2], $stroke->toArray());
    }

    /**
     * @return iterable<string, array{mixed, string}>
     */
    public static function invalidStrokes(): iterable
    {
        $valid = ['id' => 's', 'kind' => 'line', 'points' => [[0, 0], [1, 1]]];

        yield 'not an object' => ['stroke', 'A stroke is an object.'];
        yield 'no id' => [array_diff_key($valid, ['id' => true]), 'A stroke has a string id'];
        yield 'an unknown kind' => [['kind' => 'spline'] + $valid, 'A stroke has a string id'];
        yield 'a kind that is not a string' => [['kind' => 1] + $valid, 'A stroke has a string id'];
        yield 'a width that is not an integer' => [['width' => 2.5] + $valid, 'A stroke has a string id'];
        yield 'points that are not a list' => [['points' => ['a' => [0, 0]]] + $valid, 'A stroke has a string id'];
        yield 'points that are not an array' => [['points' => 'here'] + $valid, 'A stroke has a string id'];
        yield 'no point' => [['points' => [], 'kind' => 'freehand'] + $valid, 'A stroke has a string id'];
        yield 'a color that is not a string' => [['color' => 1] + $valid, 'The color of the stroke "s" is a string.'];
        yield 'a color that is not a color' => [['color' => 'red'] + $valid, 'color'];
        yield 'a point of one coordinate' => [['points' => [[0], [1, 1]]] + $valid, 'A point is a list of two integers, [x, y].'];
        yield 'a point of three coordinates' => [['points' => [[0, 0, 0], [1, 1]]] + $valid, 'A point is a list of two integers'];
        yield 'a point with keys' => [['points' => [['x' => 0, 'y' => 0], [1, 1]]] + $valid, 'A point is a list of two integers'];
        yield 'a point that is not an array' => [['points' => ['0,0', [1, 1]]] + $valid, 'A point is a list of two integers'];
        yield 'a float abscissa' => [['points' => [[0.5, 0], [1, 1]]] + $valid, 'A point is a list of two integers'];
        yield 'a float ordinate' => [['points' => [[0, 0.5], [1, 1]]] + $valid, 'A point is a list of two integers'];
        yield 'a line of three points' => [['points' => [[0, 0], [1, 1], [2, 2]]] + $valid, 'The line "s" has two points.'];
        yield 'an empty id' => [['id' => ''] + $valid, 'A stroke has an id.'];
        yield 'a width of 0' => [['width' => 0] + $valid, 'The stroke "s" is at least 1 unit wide.'];
    }

    #[DataProvider('invalidStrokes')]
    public function testItRefusesAnInvalidStroke(mixed $data, string $message): void
    {
        $this->expectException(InvalidWhiteboard::class);
        $this->expectExceptionMessageIsOrContains($message);

        Stroke::fromArray($data);
    }

    public function testAPenIs2UnitsWideByDefault(): void
    {
        self::assertSame(2, new Stroke('s', StrokeKind::Freehand, [new Point(0, 0)])->width);
    }

    public function testAStrokeOfWidth1IsAccepted(): void
    {
        self::assertSame(1, new Stroke('s', StrokeKind::Freehand, [new Point(0, 0)], 1)->width);
    }

    public function testAStrokeHasAtLeastOnePoint(): void
    {
        $this->expectExceptionObject(InvalidWhiteboard::because('The stroke "s" has at least one point.'));

        new Stroke('s', StrokeKind::Freehand, []);
    }

    public function testOnlyAFreehandStrokeTakesOtherThanTwoPoints(): void
    {
        self::assertFalse(StrokeKind::Freehand->takesTwoPoints());

        foreach ([StrokeKind::Line, StrokeKind::Arrow, StrokeKind::Rectangle, StrokeKind::Ellipse] as $kind) {
            self::assertTrue($kind->takesTwoPoints());
        }

        self::assertCount(3, new Stroke('s', StrokeKind::Freehand, [new Point(0, 0), new Point(1, 1), new Point(2, 2)])->points);
    }

    public function testTheColorIsKept(): void
    {
        $stroke = new Stroke('s', StrokeKind::Freehand, [new Point(0, 0)], color: Color::fromString('3'));

        self::assertSame('3', $stroke->toArray()['color'] ?? null);
        self::assertSame('3', $stroke->movedBy(1, 1)->color?->value);
    }

    public function testTheBoxHoldsEveryPoint(): void
    {
        $stroke = new Stroke('s', StrokeKind::Freehand, [new Point(5, -2), new Point(-3, 8), new Point(10, 4)]);

        self::assertEquals(new Rectangle(-3, -2, 13, 10), $stroke->box());
        self::assertEquals(new Rectangle(7, 7, 0, 0), new Stroke('p', StrokeKind::Freehand, [new Point(7, 7)])->box());
    }

    public function testAMoveShiftsEveryPointAndKeepsTheRest(): void
    {
        $stroke = new Stroke('s', StrokeKind::Rectangle, [new Point(1, 2), new Point(3, 4)], 6)->movedBy(10, -1);

        self::assertSame(['id' => 's', 'kind' => 'rectangle', 'points' => [[11, 1], [13, 3]], 'width' => 6], $stroke->toArray());
    }
}
