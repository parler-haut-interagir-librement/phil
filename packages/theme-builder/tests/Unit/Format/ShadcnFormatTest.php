<?php

declare(strict_types=1);

namespace Phil\ThemeBuilder\Tests\Unit\Format;

use Phil\ThemeBuilder\Exception\UnreadableThemeFile;
use Phil\ThemeBuilder\Format\ShadcnFormat;
use Phil\ThemeBuilder\Format\SkipReason;
use Phil\ThemeBuilder\Tests\Unit\PhilUx;
use Phil\ThemeBuilder\Tests\Unit\Refusal;
use Phil\ThemeBuilder\ThemeBuilder;
use Phil\UxCss\Token\Scheme;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ShadcnFormat::class)]
#[CoversClass(UnreadableThemeFile::class)]
final class ShadcnFormatTest extends TestCase
{
    /** The variables of the theme "neutral" of shadcn/ui, in OKLCH, as its documentation gives them. */
    private const string NEUTRAL = <<<'CSS'
        :root {
          --radius: 0.625rem;
          --background: oklch(1 0 0);
          --foreground: oklch(0.145 0 0);
          --card: oklch(1 0 0);
          --primary: oklch(0.205 0 0);
          --primary-foreground: oklch(0.985 0 0);
          --muted-foreground: oklch(0.556 0 0);
          --border: oklch(0.922 0 0);
          --ring: oklch(0.708 0 0);
          --chart-1: oklch(0.646 0.222 41.116);
        }

        .dark {
          --background: oklch(0.145 0 0);
          --foreground: oklch(0.985 0 0);
          --card: oklch(0.205 0 0);
          --primary: oklch(0.922 0 0);
          --primary-foreground: oklch(0.205 0 0);
          --muted-foreground: oklch(0.708 0 0);
          --border: oklch(1 0 0 / 10%);
          --ring: oklch(0.556 0 0);
        }
        CSS;

    public function testWritesTheVariablesOfBothSchemes(): void
    {
        $css = new ShadcnFormat(PhilUx::builder())->write(PhilUx::builder()->theme(['--phil-color-brand-fill-loud' => 'light-dark(oklch(0.4 0 0), oklch(0.8 0 0))']));

        self::assertMatchesRegularExpression('/\A:root \{\n    --radius: 1rem;\n    --background: oklch\([\d. ]+\);\n(?:    --[a-z0-9-]+: oklch\([\d. ]+\);\n)+\}\n\n\.dark \{\n    --background: oklch\([\d. ]+\);\n(?:    --[a-z0-9-]+: oklch\([\d. ]+\);\n)+\}\n\z/', $css);
        [$light, $dark] = explode('.dark', $css);
        self::assertStringContainsString("\n    --primary: oklch(0.4000 0.0000 0.00);\n", $light);
        self::assertStringContainsString("\n    --chart-1: oklch(0.4000 0.0000 0.00);\n", $light);
        self::assertStringContainsString("\n    --primary: oklch(0.8000 0.0000 0.00);\n", $dark);
        self::assertSame(33, substr_count($light, ';'));
        self::assertSame(32, substr_count($dark, ';'));
    }

    public function testWritesWhatTheSheetsHave(): void
    {
        $format = new ShadcnFormat(new ThemeBuilder(['']));

        self::assertSame(":root {\n    --background: oklch(1.0000 0.0000 0.00);\n}\n\n.dark {\n    --background: oklch(1.0000 0.0000 0.00);\n}\n", $format->write(new ThemeBuilder(['--phil-color-surface: oklch(1 0 0); --phil-radius-lg: 10%;'])->theme([])));
        self::assertStringContainsString('--radius: 12.5px;', $format->write(new ThemeBuilder(['--phil-radius-lg: 12.50px;'])->theme([])));
        self::assertStringContainsString('--radius: 10px;', $format->write(new ThemeBuilder(['--phil-radius-lg: 10px;'])->theme([])));
    }

    public function testAPaletteReadsBackAsItWasWritten(): void
    {
        $theme = PhilUx::builder()->palette('#1a5fb4')->theme;
        $format = new ShadcnFormat(PhilUx::builder());
        $imported = $format->read($format->write($theme));

        self::assertTrue($imported->theme->isAccessible());
        self::assertSame([SkipReason::Unknown], array_values(array_unique($imported->skipped, \SORT_REGULAR)));
        self::assertArrayHasKey('--popover', $imported->skipped);
        self::assertCount(15, $imported->theme->declarations);
        self::assertSame('calc(0.25rem * var(--phil-scale-radius))', $imported->theme->declarations['--phil-radius-unit']);

        foreach (Scheme::cases() as $scheme) {
            foreach (['brand-fill-loud', 'brand-on-loud', 'brand-fill-quiet', 'brand-on-quiet', 'focus', 'danger-fill-loud'] as $token) {
                self::assertEquals($theme->sheet->resolve('--phil-color-'.$token, $scheme), $imported->theme->sheet->resolve('--phil-color-'.$token, $scheme));
            }
        }
    }

    public function testReadsAThemeOfShadcn(): void
    {
        $imported = new ShadcnFormat(PhilUx::builder())->read(self::NEUTRAL);

        self::assertSame([
            '--phil-radius-unit' => 'calc(0.15625rem * var(--phil-scale-radius))',
            '--phil-color-surface' => 'light-dark(oklch(1.0000 0.0000 0.00), oklch(0.1450 0.0000 0.00))',
            '--phil-color-text' => 'light-dark(oklch(0.1450 0.0000 0.00), oklch(0.9850 0.0000 0.00))',
            '--phil-color-surface-raised' => 'light-dark(oklch(1.0000 0.0000 0.00), oklch(0.2050 0.0000 0.00))',
            '--phil-color-brand-fill-loud' => 'light-dark(oklch(0.2050 0.0000 0.00), oklch(0.9220 0.0000 0.00))',
            '--phil-color-brand-on-loud' => 'light-dark(oklch(0.9850 0.0000 0.00), oklch(0.2050 0.0000 0.00))',
            '--phil-color-text-muted' => 'light-dark(oklch(0.5560 0.0000 0.00), oklch(0.7080 0.0000 0.00))',
            // White at 10 % over the background of the dark scheme.
            '--phil-color-border' => 'light-dark(oklch(0.9220 0.0000 0.00), oklch(0.2542 0.0000 0.00))',
            '--phil-color-focus' => 'light-dark(oklch(0.7080 0.0000 0.00), oklch(0.5560 0.0000 0.00))',
        ], $imported->theme->declarations);
        self::assertSame(['--chart-1' => SkipReason::Unknown], $imported->skipped);
    }

    public function testEachSchemeSaysWhatItSets(): void
    {
        $format = new ShadcnFormat(PhilUx::builder('--phil-color-text: light-dark(oklch(0.1 0 0), oklch(0.9 0 0));'));

        self::assertSame(['--phil-color-text' => 'light-dark(oklch(0.1000 0.0000 0.00), oklch(1.0000 0.0000 0.00))'], $format->read('.dark{--foreground:#fff}')->theme->declarations);
        self::assertSame(['--phil-color-text' => 'oklch(0.0000 0.0000 0.00)'], $format->read(':root{--foreground:#000}')->theme->declarations);
        self::assertSame(['--phil-radius-unit' => 'calc(1px * var(--phil-scale-radius))'], $format->read('.dark{--radius:4px}')->theme->declarations);
        self::assertSame(['--foreground' => SkipReason::Unsupported], new ShadcnFormat(PhilUx::builder('--phil-color-text: canvastext;'))->read('.dark{--foreground:#fff}')->skipped);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function stylesheets(): iterable
    {
        yield 'the later rule wins' => [':root{--foreground:#fff}:root{--foreground:#000}', 'oklch(0.0000 0.0000 0.00)'];
        yield 'in a layer' => ["@layer base {\n  :root\n  {\n    --foreground : #000 ;\n  }\n}", 'oklch(0.0000 0.0000 0.00)'];
        yield 'among comments' => ['/* :root{--foreground:#fff} */:root{/*;*/--foreground:/**/#000/* ; */}/*', 'oklch(0.0000 0.0000 0.00)'];
        yield 'a comment never closed' => [':root{--foreground:#000}/* :root{--foreground:#fff}', 'oklch(0.0000 0.0000 0.00)'];
        yield 'after another declaration' => [':root{color:red;--foreground:#000;margin:0}', 'oklch(0.0000 0.0000 0.00)'];
        yield 'on the next line' => [":root{--foreground:\n#000}", 'oklch(0.0000 0.0000 0.00)'];
        yield 'a name that ends as a variable' => [':root{--foreground:#000;x--foreground:#fff}', 'oklch(0.0000 0.0000 0.00)'];
        yield 'another selector' => [':root{--foreground:#000} xdark{--foreground:#fff}.darker{--foreground:#fff}.x:root{--foreground:#fff}.dark .x{--foreground:#fff}', 'oklch(0.0000 0.0000 0.00)'];
    }

    #[DataProvider('stylesheets')]
    public function testReadsTheRulesOfTheTwoSelectors(string $css, string $expected): void
    {
        self::assertSame(['--phil-color-text' => $expected], new ShadcnFormat(PhilUx::builder())->read($css)->theme->declarations);
    }

    /**
     * @return iterable<string, array{string, SkipReason}>
     */
    public static function refused(): iterable
    {
        yield 'another notation' => ['hsl(0 0% 100%)', SkipReason::Unsupported];
        yield 'an alias' => ['var(--background)', SkipReason::Unsupported];
        yield 'empty' => ['', SkipReason::Unsupported];
        yield 'too long' => [str_repeat('x', 300), SkipReason::Unsupported];
        yield 'outside sRGB' => ['oklch(0.5 0.4 30)', SkipReason::OutsideSrgb];
        yield 'translucent over no background' => ['oklch(0 0 0 / 50%)', SkipReason::Translucent];
    }

    #[DataProvider('refused')]
    public function testNamesAValueItCannotRead(string $value, SkipReason $reason): void
    {
        $format = new ShadcnFormat(PhilUx::builder());

        self::assertSame(['--foreground' => $reason], $format->read(':root{--foreground:'.$value.'}')->skipped);
        self::assertSame(['--foreground' => $reason], $format->read(':root{--foreground:#000}.dark{--foreground:'.$value.'}')->skipped);
    }

    public function testATranslucentColourIsTheOneSeenOverTheBackgroundOfItsScheme(): void
    {
        $format = new ShadcnFormat(PhilUx::builder());

        self::assertSame(
            'light-dark(oklch(0.5982 0.0000 0.00), oklch(0.0000 0.0000 0.00))',
            $format->read(':root{--background:#fff;--foreground:oklch(0 0 0 / 0.5)}.dark{--background:#000}')->theme->declarations['--phil-color-text'],
        );
        self::assertSame(
            'oklch(0.5982 0.0000 0.00)',
            $format->read(':root{--background:#fff;--foreground:oklch(0 0 0 / 0.5)}')->theme->declarations['--phil-color-text'],
        );
        self::assertSame('oklch(1.0000 0.0000 0.00)', $format->read(':root{--background:#fff;--foreground:oklch(0 0 0 / 0)}')->theme->declarations['--phil-color-text']);
        self::assertSame(['--background' => SkipReason::Unsupported, '--foreground' => SkipReason::Translucent], $format->read(':root{--background:white;--foreground:oklch(0 0 0 / 0.5)}')->skipped);
        self::assertSame(['--foreground' => SkipReason::Translucent], $format->read(':root{--background:#fff;--foreground:oklch(0 0 0 / -0.5)}')->skipped);
    }

    /**
     * @return iterable<string, array{string, string|null}>
     */
    public static function radii(): iterable
    {
        yield 'nothing, with its unit' => ['0px', '0px'];
        yield 'rem' => ['0.625rem', '0.15625rem'];
        yield 'px' => ['10px', '2.5px'];
        yield 'without its zero' => ['.5rem', '0.125rem'];
        yield 'another unit' => ['10%', null];
        yield 'something after' => ['10pxx', null];
        yield 'a unit alone' => ['rem', null];
        yield 'negative' => ['-1px', null];
        yield 'five digits' => ['10000px', null];
        yield 'a calculation' => ['calc(1px)', null];
        yield 'something before' => ['a 1px', null];
    }

    #[DataProvider('radii')]
    public function testTheRadiusIsFourUnits(string $radius, ?string $unit): void
    {
        $imported = new ShadcnFormat(PhilUx::builder())->read(':root{--radius:'.$radius.';--foreground:#000}');

        self::assertSame(null === $unit ? null : 'calc('.$unit.' * var(--phil-scale-radius))', $imported->theme->declarations['--phil-radius-unit'] ?? null);
        self::assertSame(null === $unit ? ['--radius' => SkipReason::Unsupported] : [], $imported->skipped);
        self::assertArrayHasKey('--phil-color-text', $imported->theme->declarations);
    }

    public function testTheRadiusOfTheLightSchemeWins(): void
    {
        self::assertSame(['--phil-radius-unit' => 'calc(1px * var(--phil-scale-radius))'], new ShadcnFormat(PhilUx::builder())->read(':root{--radius:4px}.dark{--radius:8px}')->theme->declarations);
    }

    public function testARadiusOfZeroNeedsNoUnit(): void
    {
        self::assertSame(['--phil-radius-unit' => '0rem'], new ShadcnFormat(PhilUx::builder())->read(':root{--radius:0}')->theme->declarations);
    }

    public function testWhatTheSheetsDoNotHaveIsNamed(): void
    {
        $imported = new ShadcnFormat(new ThemeBuilder(['']))->read(':root{--radius:1rem;--foreground:#000;--5:1;--My_Color:red;--x:1}');

        self::assertSame([], $imported->theme->declarations);
        self::assertSame(['--radius' => SkipReason::Unsupported, '--foreground' => SkipReason::Unknown, '--5' => SkipReason::Unknown, '--My_Color' => SkipReason::Unknown, '--x' => SkipReason::Unknown], $imported->skipped);
    }

    public function testRefusesAStylesheetWithoutVariables(): void
    {
        self::assertStringContainsString('not a shadcn theme', Refusal::message(UnreadableThemeFile::class, static fn (): mixed => new ShadcnFormat(PhilUx::builder())->read('body { --foreground: #000; } :root { color: red; }')));
    }

    public function testReadsStylesheetsUpToTheirLargestSize(): void
    {
        $format = new ShadcnFormat(PhilUx::builder());
        $css = ':root{--foreground:#000}';

        self::assertCount(1, $format->read(str_pad($css, ShadcnFormat::MAX_BYTES, '/*'))->theme->declarations);
        self::assertSame('A theme file has 131072 bytes at most.', Refusal::message(UnreadableThemeFile::class, static fn (): mixed => $format->read(str_pad($css, ShadcnFormat::MAX_BYTES + 1))));
    }
}
