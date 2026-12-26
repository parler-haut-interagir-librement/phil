<?php

declare(strict_types=1);

namespace Phil\ThemeBuilder\Tests\Unit;

use Phil\ThemeBuilder\BrandTheme;
use Phil\ThemeBuilder\ColorInput;
use Phil\ThemeBuilder\ContrastColor;
use Phil\ThemeBuilder\ContrastTarget;
use Phil\ThemeBuilder\Exception\InaccessibleTheme;
use Phil\ThemeBuilder\Exception\InvalidColorInput;
use Phil\ThemeBuilder\Exception\UnknownRole;
use Phil\ThemeBuilder\ThemeBuilder;
use Phil\UxCss\Color\Oklch;
use Phil\UxCss\Contrast\ContrastRule;
use Phil\UxCss\Contrast\Pair;
use Phil\UxCss\Exception\UnreadableSheet;
use Phil\UxCss\Token\Scheme;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ThemeBuilder::class)]
#[CoversClass(BrandTheme::class)]
#[CoversClass(UnknownRole::class)]
#[CoversClass(InaccessibleTheme::class)]
final class ThemeBuilderTest extends TestCase
{
    private const string WHITE = 'oklch(1.0000 0.0000 0.00)';

    private const string BLACK = 'oklch(0.0000 0.0000 0.00)';

    public function testARoleKeepsItsOwnTextWhenItReadsOnTheBrandColour(): void
    {
        $theme = PhilUx::builder()->brand('#1a5fb4', '#99c1f1');

        self::assertSame('brand', $theme->role);
        self::assertSame(
            ['--phil-color-brand-fill-loud' => 'light-dark(oklch(0.4923 0.1506 256.36), oklch(0.7993 0.0809 253.32))'],
            $theme->declarations,
        );
        self::assertFalse($theme->usesContrastColor);
        self::assertTrue($theme->isAccessible());
        self::assertSame(
            ":root {\n    --phil-color-brand-fill-loud: light-dark(oklch(0.4923 0.1506 256.36), oklch(0.7993 0.0809 253.32));\n}\n",
            $theme->css(),
        );
    }

    public function testTheTextFallsBackToContrastColorWhenItsOwnToneIsTooWeak(): void
    {
        // phil-ux's own text on the loud brand fill is a pale tone in the light scheme: too weak on this orange.
        $theme = PhilUx::builder()->brand('#c64600', '#ff8f4f');

        self::assertSame([
            '--phil-color-brand-fill-loud' => 'light-dark(oklch(0.5657 0.1749 40.75), oklch(0.7597 0.1564 48.54))',
            '--phil-color-brand-on-loud' => \sprintf('light-dark(%s, %s)', self::WHITE, self::BLACK),
        ], $theme->declarations);
        self::assertTrue($theme->usesContrastColor);
        self::assertSame([], $theme->violations);
        self::assertSame(
            ":root {\n    --phil-color-brand-fill-loud: light-dark(oklch(0.5657 0.1749 40.75), oklch(0.7597 0.1564 48.54));\n    --phil-color-brand-on-loud: light-dark(oklch(1.0000 0.0000 0.00), oklch(0.0000 0.0000 0.00));\n}\n",
            $theme->css(),
        );
    }

    public function testAFallbackTooWeakUnderThePointerIsReported(): void
    {
        // Black reads on pure red at rest, no longer once the fill darkens towards the text of the page.
        $theme = PhilUx::builder()->brand('#ff0000');

        self::assertSame([
            '--phil-color-brand-fill-loud' => 'oklch(0.6280 0.2577 29.23)',
            '--phil-color-brand-on-loud' => self::BLACK,
        ], $theme->declarations);
        self::assertSame(
            [
                '--phil-color-brand-on-loud on --phil-color-brand-fill-loud (light, hover): 4.10:1, below 4.5:1',
                '--phil-color-brand-on-loud on --phil-color-brand-fill-loud (light, active): 3.14:1, below 4.5:1',
            ],
            array_map(strval(...), $theme->violations),
        );
    }

    public function testTheFallbackIsChosenSchemeByScheme(): void
    {
        $theme = PhilUx::builder()->brand('#ff0000', '#1a5fb4');

        self::assertSame(
            \sprintf('light-dark(%s, %s)', self::BLACK, self::WHITE),
            $theme->declarations['--phil-color-brand-on-loud'] ?? null,
        );
        self::assertTrue($theme->usesContrastColor);
    }

    public function testATextThatResolvesToNoColourFallsBackToo(): void
    {
        $builder = new ThemeBuilder([...PhilUx::sheets(), ':root { --phil-color-brand-on-loud: currentColor; }']);

        self::assertSame(self::BLACK, $builder->brand('#ff0000')->declarations['--phil-color-brand-on-loud'] ?? null);
    }

    public function testAColourTooPaleForTheSurfacesIsReportedAndNeverWritten(): void
    {
        $theme = PhilUx::builder()->brand('#f5c211');

        self::assertFalse($theme->isAccessible());
        self::assertSame(
            [
                '--phil-color-brand-fill-loud on --phil-color-surface (light): 1.62:1, below 3.0:1',
                '--phil-color-brand-fill-loud on --phil-color-surface-raised (light): 1.44:1, below 3.0:1',
            ],
            array_map(strval(...), $theme->violations),
        );

        $this->expectExceptionObject(new InaccessibleTheme(
            'The theme breaks the contrast rule: --phil-color-brand-fill-loud on --phil-color-surface (light): 1.62:1, below 3.0:1; '
            .'--phil-color-brand-fill-loud on --phil-color-surface-raised (light): 1.44:1, below 3.0:1.',
        ));

        $theme->css();
    }

    public function testTheRuleGivenChecksTheTheme(): void
    {
        $rule = new ContrastRule([new Pair('--phil-color-brand-fill-loud', '--phil-color-brand-fill-loud', ContrastRule::NON_TEXT)]);
        $theme = new ThemeBuilder(PhilUx::sheets(), $rule)->brand('#c64600', '#ff8f4f');

        self::assertSame(
            [
                '--phil-color-brand-fill-loud on --phil-color-brand-fill-loud (light): 1.00:1, below 3.0:1',
                '--phil-color-brand-fill-loud on --phil-color-brand-fill-loud (dark): 1.00:1, below 3.0:1',
            ],
            array_map(strval(...), $theme->violations),
        );
    }

    public function testPaintsAnotherRole(): void
    {
        $theme = PhilUx::builder()->brand('#c01c28', '#f66151', 'danger');

        self::assertSame('danger', $theme->role);
        self::assertSame(
            ['--phil-color-danger-fill-loud' => 'light-dark(oklch(0.5198 0.1956 24.70), oklch(0.6814 0.1860 28.95))'],
            $theme->declarations,
        );
        self::assertTrue($theme->isAccessible());
    }

    public function testRefusesARoleTheSheetsDoNotDeclare(): void
    {
        $this->expectExceptionObject(new UnknownRole(
            'The sheets declare no role "accent"; they declare: brand, neutral, danger, success, warning, info.',
        ));

        PhilUx::builder()->brand('#ff0000', role: 'accent');
    }

    public function testRefusesAColourBeforeReadingTheSheets(): void
    {
        $this->expectException(InvalidColorInput::class);

        new ThemeBuilder(['not css'])->brand('#ff0000', 'red');
    }

    public function testReadsTheSheetsOfFiles(): void
    {
        $tokens = PhilUx::builder()->sheet()->names();

        self::assertSame($tokens, ThemeBuilder::fromList(PhilUx::paths())->sheet()->names());
        self::assertSame($tokens, ThemeBuilder::fromFiles(...PhilUx::paths())->sheet()->names());
    }

    public function testRefusesASheetItCannotRead(): void
    {
        $this->expectException(UnreadableSheet::class);

        ThemeBuilder::fromFiles(PhilUx::paths()[0], \dirname(PhilUx::paths()[0]).'/missing.css');
    }

    public function testRefusesADirectoryForASheet(): void
    {
        $this->expectException(UnreadableSheet::class);

        ThemeBuilder::fromFiles(\dirname(PhilUx::paths()[0]));
    }

    public function testAThemeWithoutViolationsIsAccessible(): void
    {
        $theme = new BrandTheme('brand', ['--a' => ContrastColor::WHITE], [], false, false);

        self::assertTrue($theme->isAccessible());
        self::assertSame(":root {\n    --a: oklch(1 0 0);\n}\n", $theme->css());
        self::assertSame(self::WHITE, ColorInput::format(Oklch::fromCss(ContrastColor::WHITE)));
    }

    public function testBothTextsAreJudgedInTheThreeStates(): void
    {
        // Black alone reads on this grey at rest, and not once pressed; white reads in the three states.
        $theme = PhilUx::builder('--phil-color-brand-on-loud: canvastext;')->brand('oklch(0.566 0 0)', 'oklch(0.8 0 0)');

        self::assertTrue($theme->usesContrastColor);
        self::assertSame('light-dark('.self::WHITE.', '.self::BLACK.')', $theme->declarations['--phil-color-brand-on-loud']);
        self::assertTrue($theme->isAccessible());
    }

    public function testADarkColourAloneIsLightenedInTheDarkScheme(): void
    {
        $theme = PhilUx::builder()->brand('#000080');
        $sheet = PhilUx::builder()->theme($theme->declarations)->sheet;
        $light = $sheet->resolve('--phil-color-brand-fill-loud', Scheme::Light);
        $dark = $sheet->resolve('--phil-color-brand-fill-loud', Scheme::Dark);

        self::assertInstanceOf(Oklch::class, $light);
        self::assertInstanceOf(Oklch::class, $dark);
        self::assertTrue($theme->lightenedInDark);
        self::assertTrue($theme->isAccessible());
        self::assertSame(ColorInput::format(ColorInput::parse('#000080')), ColorInput::format($light));
        self::assertGreaterThan($light->lightness, $dark->lightness);
        self::assertEqualsWithDelta($light->hue, $dark->hue, 0.01);
    }

    public function testAColourThatReadsInBothSchemesIsTheSameInBoth(): void
    {
        $theme = PhilUx::builder()->brand('#808080');

        self::assertFalse($theme->lightenedInDark);
        self::assertSame(ColorInput::format(ColorInput::parse('#808080')), $theme->declarations['--phil-color-brand-fill-loud']);
    }

    public function testTheDarkColourGivenIsNeverTouched(): void
    {
        $theme = PhilUx::builder()->brand('#1a5fb4', '#000080');

        self::assertFalse($theme->lightenedInDark);
        self::assertSame(
            'light-dark('.ColorInput::format(ColorInput::parse('#1a5fb4')).', '.ColorInput::format(ColorInput::parse('#000080')).')',
            $theme->declarations['--phil-color-brand-fill-loud'],
        );
        self::assertFalse($theme->isAccessible());
    }

    public function testAColourNoneCanLightenIsKeptAndReported(): void
    {
        // On a dark scheme whose surfaces are white, no lighter colour stands out.
        $theme = PhilUx::builder('--phil-color-surface: oklch(1 0 0); --phil-color-surface-raised: oklch(1 0 0);')->brand('#fff5b4');

        self::assertFalse($theme->lightenedInDark);
        self::assertSame(ColorInput::format(ColorInput::parse('#fff5b4')), $theme->declarations['--phil-color-brand-fill-loud']);
        self::assertFalse($theme->isAccessible());
    }

    public function testAColourThatWorksIsItsOwnSuggestion(): void
    {
        self::assertSame(ColorInput::format(ColorInput::parse('#1a5fb4')), PhilUx::builder()->suggest('#1a5fb4'));
        self::assertSame(ColorInput::format(ColorInput::parse('#99c1f1')), PhilUx::builder()->suggest('#99c1f1', Scheme::Dark));
    }

    /**
     * @return iterable<string, array{string, Scheme}>
     */
    public static function weak(): iterable
    {
        foreach (['#f5c211', '#ff0000', '#ffffff', '#ffff00', '#00ff00'] as $color) {
            yield $color.', light' => [$color, Scheme::Light];
        }

        foreach (['#000000', '#0000ff', '#000080'] as $color) {
            yield $color.', dark' => [$color, Scheme::Dark];
        }
    }

    #[DataProvider('weak')]
    public function testASuggestionOfTheSameHuePaintsAThemeThatPasses(string $color, Scheme $scheme): void
    {
        $builder = PhilUx::builder();
        $suggested = $builder->suggest($color, $scheme);

        self::assertNotNull($suggested);
        self::assertNotSame(ColorInput::format(ColorInput::parse($color)), $suggested);
        self::assertSame(ColorInput::parse($color)->hue, ColorInput::parse($suggested)->hue);
        self::assertSame([], (Scheme::Light === $scheme ? $builder->brand($suggested) : $builder->brand('#1a5fb4', $suggested))->violations);
        self::assertSame($suggested, $builder->suggest($suggested, $scheme));
    }

    public function testAStricterTargetSuggestsAnotherColour(): void
    {
        $builder = PhilUx::builder();
        $suggested = $builder->suggest('#1a5fb4', target: ContrastTarget::AAA);

        self::assertNotNull($suggested);
        self::assertLessThan(ColorInput::parse('#1a5fb4')->lightness, ColorInput::parse($suggested)->lightness);
        self::assertTrue($builder->palette($suggested, target: ContrastTarget::AAA)->showsExactly('brand', Scheme::Light));
    }

    public function testNothingIsSuggestedWhereNoLightnessWorks(): void
    {
        // Surfaces of a middle grey leave no colour 3:1 away from both on which a text reads.
        self::assertNull(PhilUx::builder('--phil-color-surface: oklch(0 0 0); --phil-color-surface-raised: oklch(1 0 0); --phil-mix-active: 90%;')->suggest('#808080', target: ContrastTarget::AAA));
    }

    public function testASuggestionIsForARoleOfTheSheets(): void
    {
        $builder = PhilUx::builder('--phil-color-danger-on-loud: oklch(0.6 0 0);');

        // The text of `danger` reads on nothing here that white or black does not.
        self::assertNotNull($builder->suggest('#c01c28', role: 'danger'));
        $this->expectException(UnknownRole::class);
        $builder->suggest('#c01c28', role: 'nope');
    }
}
