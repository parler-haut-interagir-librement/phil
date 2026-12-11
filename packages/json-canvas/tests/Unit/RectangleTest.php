<?php

declare(strict_types=1);

namespace Phil\JsonCanvas\Tests\Unit;

use Phil\JsonCanvas\Exception\InvalidCanvas;
use Phil\JsonCanvas\Rectangle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Rectangle::class)]
#[CoversClass(InvalidCanvas::class)]
final class RectangleTest extends TestCase
{
    public function testItKnowsItsEdges(): void
    {
        $box = new Rectangle(-10, 20, 30, 40);

        self::assertSame(-10, $box->x);
        self::assertSame(20, $box->y);
        self::assertSame(20, $box->right());
        self::assertSame(60, $box->bottom());
    }

    public function testAnEmptyRectangleIsAllowed(): void
    {
        $box = new Rectangle(5, 5, 0, 0);

        self::assertSame(5, $box->right());
        self::assertSame(5, $box->bottom());
    }

    public function testANegativeWidthIsRefused(): void
    {
        $this->expectException(InvalidCanvas::class);
        $this->expectExceptionMessageIs('The canvas is invalid at width: a size is never negative.');

        new Rectangle(0, 0, -1, 0);
    }

    public function testANegativeHeightIsRefused(): void
    {
        $this->expectException(InvalidCanvas::class);
        $this->expectExceptionMessageIs('The canvas is invalid at height: a size is never negative.');

        new Rectangle(0, 0, 0, -1);
    }

    public function testItContainsWhatLiesInsideItEdgesIncluded(): void
    {
        $group = new Rectangle(0, 0, 100, 100);

        self::assertTrue($group->contains(new Rectangle(0, 0, 100, 100)));
        self::assertTrue($group->contains(new Rectangle(10, 10, 10, 10)));
        self::assertFalse($group->contains(new Rectangle(-1, 0, 10, 10)));
        self::assertFalse($group->contains(new Rectangle(0, -1, 10, 10)));
        self::assertFalse($group->contains(new Rectangle(91, 0, 10, 10)));
        self::assertFalse($group->contains(new Rectangle(0, 91, 10, 10)));
    }

    public function testTheUnionHoldsBoth(): void
    {
        $union = new Rectangle(0, 10, 10, 10)->union(new Rectangle(-5, 30, 50, 5));

        self::assertEquals(new Rectangle(-5, 10, 50, 25), $union);
        self::assertEquals($union, new Rectangle(-5, 30, 50, 5)->union(new Rectangle(0, 10, 10, 10)));
    }

    public function testItMovesWithoutChangingSize(): void
    {
        self::assertEquals(new Rectangle(3, -2, 10, 20), new Rectangle(1, 1, 10, 20)->movedBy(2, -3));
    }
}
