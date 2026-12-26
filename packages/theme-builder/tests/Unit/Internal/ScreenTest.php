<?php

declare(strict_types=1);

namespace Phil\ThemeBuilder\Tests\Unit\Internal;

use Phil\ThemeBuilder\ColorInput;
use Phil\ThemeBuilder\Internal\Screen;
use Phil\ThemeBuilder\Tests\Unit\PhilUx;
use Phil\UxCss\Color\Oklch;
use Phil\UxCss\Token\Scheme;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Screen::class)]
final class ScreenTest extends TestCase
{
    public function testTheLowerContrastCounts(): void
    {
        $black = new Oklch(0.0, 0.0, 0.0);
        // 4.508:1 as it is written, 4.491:1 as `#3174cb` is shown.
        $blue = Oklch::fromCss('oklch(0.5622 0.1506 256.36)');

        self::assertGreaterThan(4.5, $black->contrastWith($blue));
        self::assertEqualsWithDelta(4.4911, Screen::contrast($black, $blue), 0.0001);
        self::assertEqualsWithDelta(4.4911, Screen::contrast($blue, $black), 0.0001);

        // Here the pixels contrast more: the colours count.
        $lighter = Oklch::fromCss('oklch(0.5522 0.1506 256.36)');
        $pale = Oklch::fromCss('oklch(0.9900 0.0047 256.36)');
        self::assertSame($lighter->contrastWith($pale), Screen::contrast($lighter, $pale));
        self::assertEqualsWithDelta(21.0, Screen::contrast($black, new Oklch(1.0, 0.0, 0.0)), 0.0001);
    }

    /**
     * The text on this blue, lightened in the dark scheme, was announced at 4.5:1 and measured at 4.49:1 on the page.
     */
    public function testAThemeReadsOnceShown(): void
    {
        $palette = PhilUx::builder()->palette('oklch(0.5522 0.1506 256.36)');
        $brand = PhilUx::builder()->brand('oklch(0.5522 0.1506 256.36)');

        foreach ([$palette->theme->sheet, PhilUx::builder()->theme($brand->declarations)->sheet] as $sheet) {
            foreach (Scheme::cases() as $scheme) {
                $fill = $sheet->resolve('--phil-color-brand-fill-loud', $scheme);
                $text = $sheet->resolve('--phil-color-brand-on-loud', $scheme);
                self::assertInstanceOf(Oklch::class, $fill);
                self::assertInstanceOf(Oklch::class, $text);
                self::assertGreaterThanOrEqual(4.5, Screen::contrast($text, $fill), ColorInput::format($fill));
            }
        }
    }
}
