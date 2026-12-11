<?php

declare(strict_types=1);

namespace Phil\JsonCanvas\Tests\Unit;

use Phil\JsonCanvas\Color;
use Phil\JsonCanvas\Edge;
use Phil\JsonCanvas\EdgeEnd;
use Phil\JsonCanvas\Exception\InvalidCanvas;
use Phil\JsonCanvas\Extensions;
use Phil\JsonCanvas\PresetColor;
use Phil\JsonCanvas\Side;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Edge::class)]
#[CoversClass(Extensions::class)]
#[CoversClass(InvalidCanvas::class)]
final class EdgeTest extends TestCase
{
    public function testUnsetEndsAreDrawnAsTheFormatSaysAndLeftOut(): void
    {
        $edge = new Edge('e', 'a', 'b');

        self::assertSame(EdgeEnd::None, $edge->startShape());
        self::assertSame(EdgeEnd::Arrow, $edge->endShape());
        self::assertSame(['id' => 'e', 'fromNode' => 'a', 'toNode' => 'b'], $edge->toArray());
    }

    public function testEveryFieldIsWrittenInTheOrderOfTheFormat(): void
    {
        $edge = new Edge('e', 'a', 'b', Side::Top, Side::Left, EdgeEnd::Arrow, EdgeEnd::None, Color::preset(PresetColor::Red), 'causes', ['app:w' => 2]);

        self::assertSame(EdgeEnd::Arrow, $edge->startShape());
        self::assertSame(EdgeEnd::None, $edge->endShape());
        self::assertSame(
            ['id' => 'e', 'fromNode' => 'a', 'fromSide' => 'top', 'fromEnd' => 'arrow', 'toNode' => 'b', 'toSide' => 'left', 'toEnd' => 'none', 'color' => '1', 'label' => 'causes', 'app:w' => 2],
            $edge->toArray(),
        );
    }

    public function testItTouchesBothItsNodes(): void
    {
        $edge = new Edge('e', 'a', 'b');

        self::assertTrue($edge->touches('a'));
        self::assertTrue($edge->touches('b'));
        self::assertFalse($edge->touches('e'));
    }

    public function testItsLabelColorAndExtensionsChange(): void
    {
        $edge = new Edge('e', 'a', 'b', extra: [7 => 'kept'])
            ->withLabel('then')
            ->withColor(Color::fromString('#123'))
            ->withExtra('app:weight', 3)
            ->withExtra('app:gone', true)
            ->withoutExtra('app:gone')
            ->withoutExtra('app:never');

        self::assertSame('then', $edge->label);
        self::assertSame('#123', $edge->color?->value);
        self::assertSame([7 => 'kept', 'app:weight' => 3], $edge->extra);
        self::assertNull($edge->withLabel(null)->withColor(null)->label);
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function emptyIds(): iterable
    {
        yield 'its own' => ['', 'a', 'b', 'id'];
        yield 'its start' => ['e', '', 'b', 'fromNode'];
        yield 'its end' => ['e', 'a', '', 'toNode'];
    }

    #[DataProvider('emptyIds')]
    public function testAnEmptyIdIsRefused(string $id, string $from, string $to, string $field): void
    {
        $this->expectException(InvalidCanvas::class);
        $this->expectExceptionMessageIs(\sprintf('The canvas is invalid at %s: an id is never empty.', $field));

        new Edge($id, $from, $to);
    }

    public function testAnExtensionCannotTakeTheNameOfAField(): void
    {
        $this->expectException(InvalidCanvas::class);
        $this->expectExceptionMessageIs('The canvas is invalid at label: a field of the format is not an extension.');

        new Edge('e', 'a', 'b', extra: ['label' => 'x']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unprefixedNames(): iterable
    {
        yield 'no prefix' => ['weight'];
        yield 'an empty prefix' => [':weight'];
        yield 'an empty name' => ['app:'];
        yield 'a capital prefix' => ['App:weight'];
        yield 'a prefix starting with a digit' => ['1app:weight'];
        yield 'a space' => ['app:my weight'];
        yield 'a trailing newline' => ["app:weight\n"];
        yield 'a field of the format' => ['label'];
    }

    #[DataProvider('unprefixedNames')]
    public function testAnExtensionAddedByTheApplicationHasAPrefix(string $name): void
    {
        $this->expectException(InvalidCanvas::class);
        $this->expectExceptionMessageIs(\sprintf('The canvas is invalid at %s: an extension field is named with a prefix, such as "mind-map:folded".', $name));

        new Edge('e', 'a', 'b')->withExtra($name, 1);
    }

    public function testAPrefixedNameMayHoldDigitsDashesAndDots(): void
    {
        self::assertSame(['mind-map2:folded_at.v-1' => 1], new Edge('e', 'a', 'b')->withExtra('mind-map2:folded_at.v-1', 1)->extra);
    }
}
