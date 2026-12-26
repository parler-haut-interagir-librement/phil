<?php

declare(strict_types=1);

namespace Phil\ThemeBuilder\Tests\Unit\Internal;

use Phil\ThemeBuilder\ColorInput;
use Phil\ThemeBuilder\ContrastColor;
use Phil\ThemeBuilder\Internal\FillStates;
use Phil\ThemeBuilder\Internal\Screen;
use Phil\UxCss\Color\Oklch;
use Phil\UxCss\Token\Scheme;
use Phil\UxCss\Token\TokenSheet;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * On a page of black text and white surfaces, where a state darkens the fill by its share: black at 21:1 on white keeps
 * the ratios easy to follow.
 */
#[CoversClass(FillStates::class)]
final class FillStatesTest extends TestCase
{
    private const string PAGE = '--phil-color-text: oklch(0 0 0); --phil-color-surface: oklch(1 0 0); --phil-color-surface-raised: oklch(1 0 0);';

    /**
     * @return iterable<string, array{string, float}>
     */
    public static function shares(): iterable
    {
        yield 'absent, the default of the rule' => ['', 0.24];
        yield 'a percentage' => ['--phil-mix-hover: 0%; --phil-mix-active: 40%;', 0.4];
        yield 'a number' => ['--phil-mix-hover: 0; --phil-mix-active: .3;', 0.3];
        yield 'the pointer changes more than the press' => ['--phil-mix-hover: 50%; --phil-mix-active: 0%;', 0.5];
        yield 'unreadable, the default' => ['--phil-mix-hover: 0%; --phil-mix-active: calc(10% * 2);', 0.24];
        yield 'followed by something else, the default' => ['--phil-mix-hover: 0%; --phil-mix-active: 40% red;', 0.24];
        yield 'preceded by something else, the default' => ['--phil-mix-hover: 0%; --phil-mix-active: about 40%;', 0.24];
        yield 'the pointer alone, at its default' => ['--phil-mix-active: 0%;', 0.12];
        yield 'more than all of it' => ['--phil-mix-hover: 0%; --phil-mix-active: 300%;', 1.0];
    }

    /**
     * The darkest grey black still reads on in every state is, once mixed, the darkest it reads on at rest.
     */
    #[DataProvider('shares')]
    public function testATextIsReadInTheThreeStates(string $css, float $furthest): void
    {
        $states = FillStates::of(TokenSheet::fromCss(self::PAGE, $css));
        $black = Oklch::fromCss(ContrastColor::BLACK);
        $page = Oklch::fromCss(ContrastColor::BLACK);

        foreach (range(0, 100) as $lightness) {
            $grey = new Oklch($lightness / 100, 0.0, 0.0);

            self::assertSame(
                Screen::contrast($black, $grey) >= 4.5 && Screen::contrast($black, $grey->mixedWith($page, $furthest)) >= 4.5,
                $states->reaches($black, $grey, Scheme::Light),
                (string) $lightness,
            );
        }
    }

    public function testWithoutATextOfThePageTheFillIsReadAtRest(): void
    {
        $states = FillStates::of(TokenSheet::fromCss('--phil-color-text: canvastext;'));
        $black = Oklch::fromCss(ContrastColor::BLACK);

        self::assertTrue($states->reaches($black, new Oklch(0.6, 0.0, 0.0), Scheme::Light));
        self::assertFalse($states->reaches($black, new Oklch(0.4, 0.0, 0.0), Scheme::Light));
        self::assertTrue($states->reaches($black, Oklch::fromCss(ContrastColor::WHITE), Scheme::Light, 21.0));
    }

    public function testAFillStandsOutOnBothSurfaces(): void
    {
        $white = Oklch::fromCss(ContrastColor::WHITE);
        $grey = new Oklch(0.6, 0.0, 0.0);

        self::assertTrue($this->states(self::PAGE)->standsOut($grey, Scheme::Light));
        self::assertFalse($this->states(self::PAGE)->standsOut($grey, Scheme::Light, 7.0));
        self::assertFalse($this->states(self::PAGE)->standsOut($white, Scheme::Light));
        self::assertFalse($this->states(self::PAGE.'--phil-color-surface-raised: oklch(0.6 0 0);')->standsOut($grey, Scheme::Light));
        self::assertFalse($this->states(self::PAGE.'--phil-color-surface: oklch(0.6 0 0);')->standsOut($grey, Scheme::Light));
        self::assertFalse($this->states(self::PAGE.'--phil-color-surface-raised: canvas;')->standsOut($grey, Scheme::Light));
        // Black on white is exactly 21:1.
        self::assertTrue($this->states(self::PAGE)->standsOut(Oklch::fromCss(ContrastColor::BLACK), Scheme::Light, 21.0));
    }

    public function testTheTextIsTheOneThatReadsInEveryState(): void
    {
        $states = $this->states(self::PAGE);
        // At rest, black contrasts more than white on this grey; once pressed, only white reads.
        $grey = new Oklch(0.566, 0.0, 0.0);

        self::assertSame(ContrastColor::BLACK, $this->whiteOrBlack(ContrastColor::against($grey)));
        self::assertSame(ContrastColor::WHITE, $this->whiteOrBlack($states->textOn($grey, Scheme::Light)));
        self::assertSame(ContrastColor::BLACK, $this->whiteOrBlack($states->textOn(new Oklch(0.9, 0.0, 0.0), Scheme::Light)));
        self::assertSame(ContrastColor::WHITE, $this->whiteOrBlack($states->textOn(new Oklch(0.2, 0.0, 0.0), Scheme::Light)));
        // Neither reads here: the one CSS `contrast-color()` gives.
        self::assertSame(ContrastColor::BLACK, $this->whiteOrBlack($states->textOn(new Oklch(0.62, 0.0, 0.0), Scheme::Light)));
    }

    public function testAFillIsUsableWhereWhiteOrBlackReads(): void
    {
        $states = $this->states(self::PAGE);
        $grey = new Oklch(0.62, 0.0, 0.0);

        self::assertFalse($states->isUsable($grey, Scheme::Light));
        self::assertTrue($states->isUsable(new Oklch(0.5, 0.0, 0.0), Scheme::Light));
        self::assertFalse($states->isUsable(new Oklch(0.95, 0.0, 0.0), Scheme::Light), 'Black reads on it, but it is lost on the page.');
        self::assertFalse($states->isUsable(new Oklch(0.5, 0.0, 0.0), Scheme::Light, minimum: 7.0));
    }

    public function testLightensUntilTheFillIsUsable(): void
    {
        $dark = $this->states('--phil-color-text: oklch(1 0 0); --phil-color-surface: oklch(0.2 0 0); --phil-color-surface-raised: oklch(0.25 0 0);');
        $navy = ColorInput::parse('#000090');
        $lighter = $dark->lightened($navy, Scheme::Dark);

        self::assertInstanceOf(Oklch::class, $lighter);
        self::assertGreaterThan($navy->lightness, $lighter->lightness);
        self::assertSame($navy->hue, $lighter->hue);
        self::assertTrue($dark->isUsable($lighter, Scheme::Dark));
        self::assertSame('oklch(0.5703 0.2046 264.05)', $this->written($lighter));
        self::assertFalse($dark->isUsable(new Oklch($lighter->lightness - 0.005, $lighter->chroma, $lighter->hue), Scheme::Dark), 'A step darker was not enough.');

        self::assertEquals($lighter, $dark->nearest($navy, Scheme::Dark), 'Nothing darker would do.');

        $pale = new Oklch(0.9, 0.05, 90.0);
        self::assertSame($pale, $dark->lightened($pale, Scheme::Dark));
        self::assertSame(1.0, $dark->lightened($navy, Scheme::Dark, minimum: 21.0)?->lightness, 'White, though it is no whole number of steps away.');
        self::assertNull($this->states(self::PAGE)->lightened(new Oklch(0.9, 0.05, 90.0), Scheme::Light), 'A lighter one is no better on white.');
    }

    public function testTheNearestIsDarkerOrLighter(): void
    {
        $states = $this->states(self::PAGE);
        $usable = new Oklch(0.5, 0.05, 90.0);

        self::assertSame($usable, $states->nearest($usable, Scheme::Light));
        self::assertNull($states->nearest($usable, Scheme::Light, minimum: 21.0));

        foreach ([0.62, 0.75, 0.95, 1.0] as $lightness) {
            $near = $states->nearest(new Oklch($lightness, 0.05, 90.0), Scheme::Light);

            self::assertInstanceOf(Oklch::class, $near);
            self::assertTrue($states->isUsable($near, Scheme::Light));
            $distance = abs($near->lightness - $lightness);

            foreach (range(-(int) round($distance * 200) + 1, (int) round($distance * 200) - 1) as $step) {
                self::assertFalse($states->isUsable(new Oklch($lightness + $step * 0.005, 0.0, 90.0), Scheme::Light), 'A nearer one would do.');
            }
        }
    }

    public function testOnlyAWholeScaleAwayIsStillFound(): void
    {
        $states = $this->states('--phil-color-text: oklch(1 0 0); --phil-color-surface: oklch(0 0 0); --phil-color-surface-raised: oklch(0 0 0);');

        // From black, the only fill at 21:1 on black is white, at the other end of the scale.
        self::assertSame('oklch(1.0000 0.0000 0.00)', $this->written($states->nearest(Oklch::fromCss(ContrastColor::BLACK), Scheme::Dark, minimum: 21.0)));
        self::assertSame('oklch(1.0000 0.0000 0.00)', $this->written($states->lightened(Oklch::fromCss(ContrastColor::BLACK), Scheme::Dark, minimum: 21.0)));
    }

    private function states(string $css): FillStates
    {
        return FillStates::of(TokenSheet::fromCss($css));
    }

    private function whiteOrBlack(Oklch $color): string
    {
        return 1.0 === $color->lightness ? ContrastColor::WHITE : ContrastColor::BLACK;
    }

    private function written(?Oklch $color): ?string
    {
        return $color instanceof Oklch ? ColorInput::format($color) : null;
    }
}
