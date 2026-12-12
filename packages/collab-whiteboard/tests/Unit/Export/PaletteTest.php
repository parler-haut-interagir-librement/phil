<?php

declare(strict_types=1);

namespace Phil\CollabWhiteboard\Tests\Unit\Export;

use Phil\CollabWhiteboard\Exception\InvalidWhiteboard;
use Phil\CollabWhiteboard\Export\Palette;
use Phil\JsonCanvas\Color;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Palette::class)]
#[CoversClass(InvalidWhiteboard::class)]
final class PaletteTest extends TestCase
{
    public function testItResolvesPresetsHexColorsAndTheDefault(): void
    {
        $palette = new Palette();

        self::assertSame('#e93147', $palette->resolve(Color::fromString('1'), '#000'));
        self::assertSame('#7852ee', $palette->resolve(Color::fromString('6'), '#000'));
        self::assertSame('#AbC', $palette->resolve(Color::fromString('#AbC'), '#000'));
        self::assertSame('#000', $palette->resolve(null, '#000'));
        self::assertSame(['#1e1e1e', '#7e7e7e', '#ffffff', '#222222'], [$palette->ink, $palette->line, $palette->paper, $palette->text]);
    }

    public function testEveryPresetHasAColor(): void
    {
        $this->expectExceptionObject(InvalidWhiteboard::because('The palette has a color for the preset "6".'));

        new Palette(['1' => '#000', '2' => '#000', '3' => '#000', '4' => '#000', '5' => '#000']);
    }

    public function testEveryColorIsAHexColor(): void
    {
        $presets = ['1' => '#000', '2' => '#000', '3' => '#000', '4' => '#000', '5' => '#000', '6' => '#ABCDEF'];
        self::assertSame('#ABCDEF', new Palette($presets)->resolve(Color::fromString('6'), '#000'));

        foreach (['red', '#12', '#1234', '#abcdeg', "#abc\n", ' #abc'] as $color) {
            try {
                new Palette(ink: $color);
                self::fail(\sprintf('"%s" was taken for a hex color.', $color));
            } catch (InvalidWhiteboard $invalidWhiteboard) {
                self::assertSame(\sprintf('"%s" is not a hex color.', $color), $invalidWhiteboard->getMessage());
            }
        }

        foreach (['line', 'paper', 'text'] as $name) {
            try {
                new Palette(...[$name => 'none']);
                self::fail(\sprintf('The %s took a color that is not hex.', $name));
            } catch (InvalidWhiteboard) {
            }
        }

        $this->expectException(InvalidWhiteboard::class);

        new Palette(array_replace($presets, ['6' => 'blue']));
    }
}
