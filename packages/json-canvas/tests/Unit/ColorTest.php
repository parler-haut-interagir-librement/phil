<?php

declare(strict_types=1);

namespace Phil\JsonCanvas\Tests\Unit;

use Phil\JsonCanvas\Color;
use Phil\JsonCanvas\Exception\InvalidCanvas;
use Phil\JsonCanvas\PresetColor;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Color::class)]
#[CoversClass(InvalidCanvas::class)]
final class ColorTest extends TestCase
{
    public function testAPresetIsKeptAsItsNumber(): void
    {
        $color = Color::preset(PresetColor::Cyan);

        self::assertSame('5', $color->value);
        self::assertSame('5', (string) $color);
        self::assertSame(PresetColor::Cyan, $color->presetColor());
        self::assertSame(PresetColor::Red, Color::fromString('1')->presetColor());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function hexColors(): iterable
    {
        yield 'six digits' => ['#ff0000'];
        yield 'six digits in capitals' => ['#A0B1C2'];
        yield 'three digits' => ['#0aF'];
    }

    #[DataProvider('hexColors')]
    public function testAHexColorIsKeptAsWritten(string $value): void
    {
        $color = Color::fromString($value);

        self::assertSame($value, $color->value);
        self::assertNull($color->presetColor());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notColors(): iterable
    {
        yield 'a preset out of range' => ['7'];
        yield 'a zero' => ['0'];
        yield 'a name' => ['red'];
        yield 'no hash' => ['ff0000'];
        yield 'four digits' => ['#ff00'];
        yield 'eight digits' => ['#ff000000'];
        yield 'not hex' => ['#gg0000'];
        yield 'a trailing newline' => ["#ff0000\n"];
        yield 'a style injected' => ['#fff;background:url(x)'];
        yield 'a leading text' => ['x#fff'];
        yield 'empty' => [''];
    }

    #[DataProvider('notColors')]
    public function testAnythingElseIsRefused(string $value): void
    {
        $this->expectException(InvalidCanvas::class);
        $this->expectExceptionMessageIs(\sprintf('The canvas is invalid at color: "%s" is neither a preset from "1" to "6" nor a hex color.', $value));

        Color::fromString($value);
    }
}
