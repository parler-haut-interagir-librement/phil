<?php

declare(strict_types=1);

namespace Phil\ThemeBuilder\Tests\Unit;

use Phil\ThemeBuilder\ReadablePair;
use Phil\ThemeBuilder\ReadablePairs;
use Phil\UxCss\Contrast\ContrastRule;
use Phil\UxCss\Token\TokenSheet;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReadablePairs::class)]
#[CoversClass(ReadablePair::class)]
final class ReadablePairsTest extends TestCase
{
    private const string SHEET = '
        --phil-red-10: oklch(0.1 0 0);
        --phil-red-60: oklch(0.6 0 0);
        --phil-red-99: oklch(1 0 0);
        --phil-blue-99: oklch(1 0 0);
        --phil-blue-00: oklch(0 0 0);
        --phil-green-99: oklch(1 0 0);
    ';

    public function testTheStrongestFirstThenByName(): void
    {
        self::assertSame(
            ['blue-99 blue-00 21.0', 'red-99 blue-00 21.0', 'blue-99 red-10 20.6', 'red-99 red-10 20.6', 'red-60 blue-00 5.3', 'red-60 red-10 5.2'],
            $this->names(['red', 'blue']),
        );
    }

    public function testTheHuesNamedAlone(): void
    {
        self::assertSame(['blue-99 blue-00 21.0'], $this->names(['blue']));
        self::assertSame([], $this->names(['nope']));
    }

    public function testALowerMinimumAddsThePairsForLargeText(): void
    {
        self::assertContains('red-99 red-60 3.9', $this->names(['red'], ContrastRule::NON_TEXT));
        self::assertNotContains('red-99 red-60 3.9', $this->names(['red']));
        self::assertSame(['blue-99 blue-00 21.0'], $this->names(['blue'], 21.0));
        // Two whites of two hues are a pair, in the order of the sheet; a tone is none with itself.
        self::assertSame(['blue-99 blue-00 21.0', 'green-99 blue-00 21.0', 'blue-99 green-99 1.0'], $this->names(['blue', 'green'], 1.0));
    }

    public function testForTextFromTheContrastOfTheRule(): void
    {
        self::assertTrue(new ReadablePair('--a', '--b', 4.5)->isForText());
        self::assertFalse(new ReadablePair('--a', '--b', 4.49)->isForText());
    }

    /**
     * @param non-empty-list<string> $hues
     *
     * @return list<string>
     */
    private function names(array $hues, float $minimum = ContrastRule::TEXT): array
    {
        return array_map(
            static fn (ReadablePair $pair): string => \sprintf('%s %s %.1f', substr($pair->lighter, 7), substr($pair->darker, 7), $pair->ratio),
            ReadablePairs::among(TokenSheet::fromCss(self::SHEET), $hues, $minimum),
        );
    }
}
