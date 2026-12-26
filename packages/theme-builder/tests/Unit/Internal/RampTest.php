<?php

declare(strict_types=1);

namespace Phil\ThemeBuilder\Tests\Unit\Internal;

use Phil\ThemeBuilder\ColorInput;
use Phil\ThemeBuilder\Internal\Ramp;
use Phil\UxCss\Token\TokenSheet;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Ramp::class)]
final class RampTest extends TestCase
{
    /**
     * A tone darkens or lightens a little with its chroma, enough to matter beside a tone at the limit of the rule.
     *
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function neighbours(): iterable
    {
        yield 'none' => ['#00c000', '', '--phil-brand-50', 'oklch(0.5000 0.1702 142.50)'];
        yield '40 apart, 3:1' => ['#00c000', '--phil-grey-90: oklch(0.79 0 0);', '--phil-brand-50', 'oklch(0.5000 0.0714 142.50)'];
        yield '50 apart, 4.5:1' => ['#00c000', '--phil-grey-90: oklch(0.785 0 0);', '--phil-brand-40', 'oklch(0.4000 0.0905 142.50)'];
        yield 'after one too near to count' => ['#00c000', '--phil-grey-45: oklch(0.45 0 0); --phil-grey-90: oklch(0.79 0 0);', '--phil-brand-50', 'oklch(0.5000 0.0714 142.50)'];
        yield 'of the same hue, about to be replaced' => ['#00c000', '--phil-brand-90: oklch(0.79 0 0);', '--phil-brand-50', 'oklch(0.5000 0.1702 142.50)'];
        yield 'that no chroma satisfies: a grey' => ['#e155ff', '--phil-grey-90: oklch(0.5 0 0);', '--phil-brand-50', 'oklch(0.5000 0.0000 320.05)'];
    }

    #[DataProvider('neighbours')]
    public function testAToneGivesUpTheChromaThatBreaksThePalette(string $color, string $css, string $tone, string $expected): void
    {
        self::assertSame($expected, Ramp::of('brand', ColorInput::parse($color), TokenSheet::fromCss($css))[$tone]);
    }
}
