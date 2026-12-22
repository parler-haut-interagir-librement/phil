<?php

declare(strict_types=1);

namespace Phil\UxCss\Tests\Unit\Stylesheet;

use Phil\UxCss\Contrast\ContrastRule;
use Phil\UxCss\Contrast\Violation;
use Phil\UxCss\Token\Scheme;
use Phil\UxCss\Token\TokenSheet;
use Phil\UxCss\Token\Tone;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The families a site imports on demand, one sheet each: those of Tailwind CSS and the five Open Props adds, numbered
 * and checked like the palette, which keeps our six.
 */
#[CoversNothing]
final class FamiliesTest extends TestCase
{
    private const string CSS = __DIR__.'/../../../css/';

    /**
     * The 26 families of Tailwind CSS 4, less the six of the palette, which keep their own hues.
     */
    private const array TAILWIND = [
        'orange', 'yellow', 'lime', 'emerald', 'teal', 'cyan', 'sky', 'indigo', 'purple', 'fuchsia', 'pink', 'rose',
        'slate', 'gray', 'zinc', 'stone', 'mauve', 'olive', 'mist', 'taupe',
    ];

    private const array OPEN_PROPS = ['brown', 'camo', 'choco', 'jungle', 'sand'];

    private const array PALETTE = ['neutral', 'brand', 'red', 'green', 'amber', 'blue', 'violet'];

    public function testEachFamilyHasItsOwnSheet(): void
    {
        $expected = [...self::TAILWIND, ...self::OPEN_PROPS];
        sort($expected);

        self::assertSame($expected, $this->families());
    }

    public function testEachSheetHoldsThirteenTonesOfItsFamilyNumberedByLightness(): void
    {
        foreach ($this->families() as $family) {
            $tones = TokenSheet::fromFiles($this->path($family))->tones();

            self::assertSame(
                ['05', '10', '15', '20', '30', '40', '50', '60', '70', '80', '90', '95', '99'],
                array_map(static fn (Tone $tone): string => \sprintf('%02d', $tone->number), $tones),
                $family,
            );

            foreach ($tones as $tone) {
                self::assertSame($family, $tone->hue, $tone->name());
                self::assertSame($tone->number, (int) round($tone->color->lightness * 100), $tone->name());
            }
        }
    }

    public function testThePaletteAndEveryFamilyTogetherKeepTheContrastRule(): void
    {
        $sheet = TokenSheet::fromFiles(
            self::CSS.'tokens/palette.css',
            ...array_map($this->path(...), $this->families()),
        );

        // The palette part of the rule only: without the roles, the pairs of the page are missing, in a scheme each.
        $palette = array_filter(new ContrastRule()->check($sheet), static fn (Violation $violation): bool => !$violation->scheme instanceof Scheme);

        self::assertSame([], array_map(static fn (Violation $violation): string => (string) $violation, array_values($palette)));
    }

    public function testNoFamilyRedeclaresTheTonesOfThePalette(): void
    {
        foreach ($this->families() as $family) {
            self::assertNotContains($family, self::PALETTE);

            foreach (TokenSheet::fromFiles($this->path($family))->names() as $name) {
                self::assertStringStartsWith('--phil-'.$family.'-', $name);
            }
        }
    }

    public function testEachSheetFillsThePaletteLayerAndCreditsItsSource(): void
    {
        foreach ($this->families() as $family) {
            $css = (string) file_get_contents($this->path($family));
            $source = \in_array($family, self::OPEN_PROPS, true) ? 'Open Props, MIT License' : 'Tailwind CSS, MIT License';

            self::assertMatchesRegularExpression('/^@layer phil\.palette \{\n    :root \{$/m', $css, $family);
            self::assertStringContainsString($source, $css, $family);
        }
    }

    public function testTheDistributedFamiliesAreTheSources(): void
    {
        foreach ($this->families() as $family) {
            self::assertFileEquals($this->path($family), __DIR__.'/../../../dist/families/'.$family.'.css', 'dist/families/ is stale: run php bin/build.php in the package');
        }
    }

    /**
     * @return list<string>
     */
    private function families(): array
    {
        $files = glob(self::CSS.'families/*.css');
        self::assertIsArray($files);

        $families = array_map(static fn (string $path): string => basename($path, '.css'), $files);
        sort($families);

        return $families;
    }

    private function path(string $family): string
    {
        return self::CSS.'families/'.$family.'.css';
    }
}
