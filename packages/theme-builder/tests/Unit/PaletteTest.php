<?php

declare(strict_types=1);

namespace Phil\ThemeBuilder\Tests\Unit;

use Phil\ThemeBuilder\ColorInput;
use Phil\ThemeBuilder\ContrastTarget;
use Phil\ThemeBuilder\Exception\InvalidColorInput;
use Phil\ThemeBuilder\Exception\UnknownRole;
use Phil\ThemeBuilder\Internal\Ramp;
use Phil\ThemeBuilder\Internal\RoleGrid;
use Phil\ThemeBuilder\PaletteTheme;
use Phil\ThemeBuilder\ThemeBuilder;
use Phil\UxCss\Color\Oklch;
use Phil\UxCss\Contrast\ContrastRule;
use Phil\UxCss\Contrast\Violation;
use Phil\UxCss\Token\Scheme;
use Phil\UxCss\Token\Tone;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ThemeBuilder::class)]
#[CoversClass(PaletteTheme::class)]
#[CoversClass(ContrastTarget::class)]
#[CoversClass(Ramp::class)]
#[CoversClass(RoleGrid::class)]
final class PaletteTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string|null, ContrastTarget}>
     */
    public static function colors(): iterable
    {
        foreach (['#ffffff', '#000000', '#808080', '#ffff00', '#0000ff', '#00ff00', '#ff0000', '#1a5fb4'] as $color) {
            foreach (ContrastTarget::cases() as $target) {
                yield $color.', '.$target->value => [$color, null, $target];
            }
        }

        yield 'two colours, AA' => ['#1a5fb4', '#7a3e9d', ContrastTarget::AA];
        yield 'two colours, AAA' => ['#f5c211', '#00ffff', ContrastTarget::AAA];
    }

    #[DataProvider('colors')]
    public function testAPaletteBreaksNoRule(string $brand, ?string $accent, ContrastTarget $target): void
    {
        $palette = PhilUx::builder()->palette($brand, $accent, $target);

        self::assertSame([], array_map(strval(...), $palette->theme->violations));
        self::assertSame($target, $palette->target);
        self::assertSame(null === $accent ? ['brand'] : ['brand', 'accent'], array_keys($palette->moved));

        foreach (array_filter(['brand' => $brand, 'accent' => $accent], is_string(...)) as $role => $color) {
            foreach (['on-quiet', 'on-loud'] as $text) {
                self::assertGreaterThanOrEqual($target->ratio(), $this->ratio($palette, $role.'-'.$text, $role.'-fill-'.substr($text, 3)));
            }

            foreach (Scheme::cases() as $scheme) {
                $fill = $palette->theme->sheet->resolve('--phil-color-'.$role.'-fill-loud', $scheme);
                self::assertInstanceOf(Oklch::class, $fill);
                self::assertSame($palette->showsExactly($role, $scheme), ColorInput::format($fill) === ColorInput::format(ColorInput::parse($color)));
            }
        }

        foreach (['surface', 'surface-raised'] as $surface) {
            self::assertGreaterThanOrEqual($target->ratio(), $this->ratio($palette, 'link', $surface));
        }
    }

    /**
     * The whole theme of one colour, as it is written: the tones, the six properties of the role, the links.
     */
    public function testTheThemeOfOneColour(): void
    {
        self::assertSame([
            '--phil-brand-05' => 'oklch(0.0500 0.0301 256.36)',
            '--phil-brand-10' => 'oklch(0.1000 0.0376 256.36)',
            '--phil-brand-15' => 'oklch(0.1500 0.0527 256.36)',
            '--phil-brand-20' => 'oklch(0.2000 0.0677 256.36)',
            '--phil-brand-30' => 'oklch(0.3000 0.1043 256.36)',
            '--phil-brand-40' => 'oklch(0.4000 0.1387 256.36)',
            '--phil-brand-50' => 'oklch(0.5000 0.1506 256.36)',
            '--phil-brand-60' => 'oklch(0.6000 0.1506 256.36)',
            '--phil-brand-70' => 'oklch(0.7000 0.1506 256.36)',
            '--phil-brand-80' => 'oklch(0.8000 0.1019 256.36)',
            '--phil-brand-90' => 'oklch(0.9000 0.0490 256.36)',
            '--phil-brand-95' => 'oklch(0.9500 0.0240 256.36)',
            '--phil-brand-99' => 'oklch(0.9900 0.0047 256.36)',
            '--phil-color-brand-fill-quiet' => 'light-dark(var(--phil-brand-95), var(--phil-brand-20))',
            '--phil-color-brand-fill-loud' => 'light-dark(oklch(0.4923 0.1506 256.36), oklch(0.5673 0.1506 256.36))',
            '--phil-color-brand-border-quiet' => 'light-dark(var(--phil-brand-80), var(--phil-brand-30))',
            '--phil-color-brand-border-loud' => 'light-dark(var(--phil-brand-50), var(--phil-brand-60))',
            '--phil-color-brand-on-quiet' => 'light-dark(var(--phil-brand-30), var(--phil-brand-90))',
            '--phil-color-brand-on-loud' => 'light-dark(var(--phil-brand-95), var(--phil-brand-10))',
            '--phil-color-link' => 'light-dark(var(--phil-brand-40), var(--phil-brand-70))',
        ], PhilUx::builder()->palette('#1a5fb4')->theme->declarations);
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function loudFills(): iterable
    {
        $noState = '--phil-mix-hover: 0%; --phil-mix-active: 0%;';
        $raised = static fn (string $lightness): string => '--phil-color-surface-raised: light-dark(oklch('.$lightness.' 0 0), oklch(0.22 0 0));';
        $yellow = 'oklch(0.9680 0.2110 109.77)';

        yield 'a tone for a colour lost on the page' => ['#ffff00', '', 'light-dark(var(--phil-brand-40), '.$yellow.')', 'light-dark(var(--phil-brand-95), var(--phil-brand-10))'];
        yield 'a darker tone on a darker surface' => ['#ffff00', $raised('0.66'), 'light-dark(var(--phil-brand-30), '.$yellow.')', 'light-dark(var(--phil-brand-95), var(--phil-brand-10))'];
        yield 'the darkest tone' => ['#ffff00', $raised('0.55'), 'light-dark(var(--phil-brand-20), '.$yellow.')', 'light-dark(var(--phil-brand-95), var(--phil-brand-10))'];
        yield 'the second text of each scheme' => ['#b4446e', '', 'light-dark(oklch(0.5505 0.1505 0.03), oklch(0.5805 0.1505 0.03))', 'light-dark(var(--phil-brand-99), var(--phil-brand-05))'];
        yield 'white where no tone reads' => ['#e6007a', '', 'oklch(0.5991 0.2429 360.00)', 'light-dark(oklch(1.0000 0.0000 0.00), var(--phil-brand-10))'];
        yield 'a dark text in the light scheme' => ['#9a747f', $noState, 'oklch(0.5998 0.0500 359.62)', 'var(--phil-brand-10)'];
        yield 'the darkest text in the light scheme' => ['#398526', $noState, 'oklch(0.5484 0.1499 139.99)', 'var(--phil-brand-05)'];
    }

    #[DataProvider('loudFills')]
    public function testTheLoudFillAndItsText(string $color, string $css, string $fill, string $text): void
    {
        $declarations = PhilUx::builder($css)->palette($color)->theme->declarations;

        self::assertSame($fill, $declarations['--phil-color-brand-fill-loud']);
        self::assertSame($text, $declarations['--phil-color-brand-on-loud']);
    }

    /**
     * A page whose text is grey, and a press that mixes most of it in: no text of the palette reaches 7:1.
     */
    public function testAStricterTargetIsCheckedOnEveryTextOfTheRoles(): void
    {
        $css = static fn (string $raised): string => '--phil-color-text: light-dark(oklch(0.7 0 0), oklch(0.3 0 0)); --phil-mix-active: 70%; --phil-color-surface-raised: light-dark(oklch('.$raised.' 0 0), oklch(0.22 0 0));';
        $palette = PhilUx::builder($css('0.66'))->palette('#ffff00', '#7a3e9d', ContrastTarget::AAA);
        $violations = $palette->theme->violations;
        self::assertFalse($palette->showsExactly('brand', Scheme::Light), 'The last tone, for want of one that reads.');
        $texts = array_map(static fn (Violation $violation): string => $violation->foreground, array_filter($violations, static fn (Violation $violation): bool => 7.0 === $violation->minimum));
        sort($texts);

        self::assertSame(['--phil-color-accent-on-loud', '--phil-color-accent-on-quiet', '--phil-color-brand-on-loud', '--phil-color-brand-on-quiet', '--phil-color-link'], $texts);
        self::assertCount(48, array_filter($violations, static fn (Violation $violation): bool => 7.0 !== $violation->minimum), 'What breaks the rule itself stays reported.');

        // The links are below 4.5:1 here: the rule says so already.
        $violations = PhilUx::builder($css('0.5'))->palette('#ffff00', '#7a3e9d', ContrastTarget::AAA)->theme->violations;
        self::assertNotContains('--phil-color-link 7', array_map(static fn (Violation $violation): string => $violation->foreground.' '.$violation->minimum, $violations));
        self::assertContains('--phil-color-link 4.5', array_map(static fn (Violation $violation): string => $violation->foreground.' '.$violation->minimum, $violations));
    }

    public function testTheTonesKeepTheHueAndStayInsideSrgb(): void
    {
        $palette = PhilUx::builder()->palette('#f5c211', '#7a3e9d');
        $tones = $palette->theme->sheet->tones();

        foreach (['brand' => '#f5c211', 'accent' => '#7a3e9d'] as $hue => $color) {
            $own = array_values(array_filter($tones, static fn (Tone $tone): bool => $tone->hue === $hue));
            $numbers = array_map(static fn (Tone $tone): int => $tone->number, $own);
            sort($numbers);

            self::assertSame([5, 10, 15, 20, 30, 40, 50, 60, 70, 80, 90, 95, 99], $numbers);

            foreach ($own as $tone) {
                self::assertTrue($tone->color->isInSrgbGamut());
                self::assertSame($tone->number / 100, $tone->color->lightness);
                self::assertSame(ColorInput::parse($color)->hue, $tone->color->hue);
            }
        }
    }

    public function testTheSecondColourAddsARole(): void
    {
        $theme = PhilUx::builder()->palette('#1a5fb4', '#7a3e9d')->theme;

        self::assertContains('accent', $theme->sheet->roles());
        self::assertNotContains('accent', PhilUx::builder()->palette('#1a5fb4')->theme->sheet->roles());
        self::assertSame(ColorInput::format(ColorInput::parse('#7a3e9d')), ColorInput::format($theme->sheet->resolve('--phil-color-accent-fill-loud', Scheme::Light) ?? Oklch::fromCss('oklch(0 0 0)')));
        self::assertStringContainsString('--phil-brand-', $theme->declarations['--phil-color-link']);
    }

    public function testARoleAccentOfTheSiteIsPaintedAgain(): void
    {
        $own = '--phil-accent-40: oklch(0.4 0.1 20);';

        foreach (['fill-quiet', 'fill-loud', 'border-quiet', 'border-loud', 'on-quiet', 'on-loud'] as $member) {
            $own .= '--phil-color-accent-'.$member.': var(--phil-accent-40);';
        }

        self::assertNotSame([], PhilUx::builder($own)->theme([])->violations);
        self::assertSame([], PhilUx::builder($own)->palette('#1a5fb4', '#7a3e9d')->theme->violations);
    }

    public function testSaysWhereAnotherToneStandsForTheColour(): void
    {
        $palette = PhilUx::builder()->palette('#ffff00', '#000080');

        self::assertSame(['brand' => [Scheme::Light], 'accent' => [Scheme::Dark]], $palette->moved);
        self::assertFalse($palette->showsExactly('brand', Scheme::Light));
        self::assertTrue($palette->showsExactly('brand', Scheme::Dark));
        self::assertFalse($palette->showsExactly('danger', Scheme::Dark), 'A role the palette does not paint shows no colour typed.');
    }

    /**
     * Surfaces too close to the tones for 7:1, not for 4.5:1: only the stricter target is broken.
     */
    public function testATargetOutOfReachIsReportedOnce(): void
    {
        $css = '--phil-color-surface-raised: light-dark(oklch(0.66 0 0), oklch(0.22 0 0));';
        $palette = PhilUx::builder($css)->palette('#1a5fb4', target: ContrastTarget::AAA);
        $strict = array_values(array_filter($palette->theme->violations, static fn (Violation $violation): bool => 7.0 === $violation->minimum));
        $pairs = array_map(static fn (Violation $violation): string => $violation->foreground.' '.$violation->background.' '.$violation->scheme?->value.' '.$violation->state->value, $palette->theme->violations);

        self::assertNotSame([], $strict);
        self::assertSame($pairs, array_values(array_unique($pairs)));

        foreach ($strict as $violation) {
            self::assertGreaterThanOrEqual(ContrastRule::TEXT, $violation->ratio);
            self::assertLessThan(7.0, $violation->ratio);
            self::assertMatchesRegularExpression('/^--phil-color-(?:link|brand-on-(?:quiet|loud))$/D', $violation->foreground);
        }

        self::assertSame([], array_filter(PhilUx::builder($css)->palette('#1a5fb4')->theme->violations, static fn (Violation $violation): bool => 7.0 === $violation->minimum));
    }

    public function testNeedsTheRoleBrand(): void
    {
        $this->expectException(UnknownRole::class);

        new ThemeBuilder(['--phil-color-text: oklch(0 0 0);'])->palette('#1a5fb4');
    }

    public function testRefusesASecondColourItCannotRead(): void
    {
        $this->expectException(InvalidColorInput::class);

        PhilUx::builder()->palette('#1a5fb4', 'blue');
    }

    /**
     * The lower ratio of the two schemes.
     */
    private function ratio(PaletteTheme $palette, string $text, string $background): float
    {
        return min(array_map(static function (Scheme $scheme) use ($palette, $text, $background): float {
            $over = $palette->theme->sheet->resolve('--phil-color-'.$text, $scheme);
            $under = $palette->theme->sheet->resolve('--phil-color-'.$background, $scheme);
            self::assertInstanceOf(Oklch::class, $over);
            self::assertInstanceOf(Oklch::class, $under);

            return $over->contrastWith($under);
        }, Scheme::cases()));
    }
}
