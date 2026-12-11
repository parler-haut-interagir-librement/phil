<?php

declare(strict_types=1);

namespace Phil\JsonCanvas\Tests\Unit;

use Phil\JsonCanvas\Exception\InvalidCanvas;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(InvalidCanvas::class)]
final class InvalidCanvasTest extends TestCase
{
    public function testAnErrorTakesThePathOfTheObjectThatHoldsTheField(): void
    {
        $invalid = InvalidCanvas::at('subpath', 'a subpath starts with "#"')->within('nodes[1]');

        self::assertSame('nodes[1].subpath', $invalid->path);
        self::assertSame('a subpath starts with "#"', $invalid->reason);
        self::assertSame('The canvas is invalid at nodes[1].subpath: a subpath starts with "#".', $invalid->getMessage());
    }

    public function testAnErrorAlreadyInTheObjectKeepsItsPath(): void
    {
        $invalid = InvalidCanvas::at('nodes[1].x', 'an integer is expected');

        self::assertSame($invalid, $invalid->within('nodes[1]'));
    }

    public function testAPathThatOnlyStartsWithTheSameLettersIsNotInTheObject(): void
    {
        self::assertSame('nodes.nodes[1].x', InvalidCanvas::at('nodes[1].x', 'an integer is expected')->within('nodes')->path);
    }
}
