<?php

declare(strict_types=1);

namespace Phil\ThemeBuilder\Internal;

use Phil\ThemeBuilder\ContrastColor;
use Phil\UxCss\Color\Oklch;
use Phil\UxCss\Contrast\ContrastRule;
use Phil\UxCss\Exception\InvalidColor;
use Phil\UxCss\Token\Scheme;
use Phil\UxCss\Token\TokenSheet;

/**
 * @internal what a fill becomes at rest, under the pointer and pressed, and what reads on it in all three; it chooses
 *           the colours, `ContrastRule` still checks them
 */
final readonly class FillStates
{
    /**
     * @param list<float> $shares how far each state mixes the fill towards the text of the page
     */
    private function __construct(private TokenSheet $sheet, private array $shares)
    {
    }

    public static function of(TokenSheet $sheet): self
    {
        return new self($sheet, [
            0.0,
            self::share($sheet->value('--phil-mix-hover'), 0.12),
            self::share($sheet->value('--phil-mix-active'), 0.24),
        ]);
    }

    /**
     * @throws InvalidColor
     */
    public function reaches(Oklch $text, Oklch $fill, Scheme $scheme, float $minimum = ContrastRule::TEXT): bool
    {
        $page = $this->sheet->resolve('--phil-color-text', $scheme);

        if (!$page instanceof Oklch) {
            return Screen::contrast($text, $fill) >= $minimum;
        }

        return array_all($this->shares, static fn (float $share): bool => Screen::contrast($text, $fill->mixedWith($page, $share)) >= $minimum);
    }

    /**
     * Whether a colour reaches a contrast on both surfaces of the page.
     *
     * @throws InvalidColor
     */
    public function standsOut(Oklch $color, Scheme $scheme, float $minimum = ContrastRule::NON_TEXT): bool
    {
        foreach (['--phil-color-surface', '--phil-color-surface-raised'] as $surface) {
            $under = $this->sheet->resolve($surface, $scheme);

            if (!$under instanceof Oklch || Screen::contrast($color, $under) < $minimum) {
                return false;
            }
        }

        return true;
    }

    /**
     * White or black, the one that reads on the fill in every state; what `contrast-color()` gives when neither does.
     *
     * @throws InvalidColor
     */
    public function textOn(Oklch $fill, Scheme $scheme, float $minimum = ContrastRule::TEXT): Oklch
    {
        $best = ContrastColor::against($fill);
        $other = Oklch::fromCss(1.0 === $best->lightness ? ContrastColor::BLACK : ContrastColor::WHITE);

        return !$this->reaches($best, $fill, $scheme, $minimum) && $this->reaches($other, $fill, $scheme, $minimum) ? $other : $best;
    }

    /**
     * Whether the colour can fill a control: seen on the surfaces, and white or black read on it in every state. Where
     * the text of a role reads, one of them does too.
     *
     * @throws InvalidColor
     */
    public function isUsable(Oklch $fill, Scheme $scheme, float $minimum = ContrastRule::TEXT): bool
    {
        return $this->standsOut($fill, $scheme) && $this->reaches($this->textOn($fill, $scheme, $minimum), $fill, $scheme, $minimum);
    }

    /**
     * The colour itself when it is usable, else the nearest lighter one of the same hue that is; null when none is.
     *
     * @throws InvalidColor
     */
    public function lightened(Oklch $fill, Scheme $scheme, float $minimum = ContrastRule::TEXT): ?Oklch
    {
        return $this->first($fill, [1], $scheme, $minimum);
    }

    /**
     * The nearest usable colour of the same hue, darker or lighter; null when none is.
     *
     * @throws InvalidColor
     */
    public function nearest(Oklch $fill, Scheme $scheme, float $minimum = ContrastRule::TEXT): ?Oklch
    {
        return $this->first($fill, [-1, 1], $scheme, $minimum);
    }

    /**
     * The first usable colour from this one outwards, half a hundredth of lightness at a time.
     *
     * @param list<int> $directions 1 to lighten, -1 to darken
     *
     * @throws InvalidColor
     */
    private function first(Oklch $fill, array $directions, Scheme $scheme, float $minimum): ?Oklch
    {
        foreach (range(0.0, 1.0, 0.005) as $step) {
            foreach ($directions as $direction) {
                $near = 0.0 === $step ? $fill : Gamut::fit($fill->lightness + $direction * $step, $fill->chroma, $fill->hue);

                if ($this->isUsable($near, $scheme, $minimum)) {
                    return $near;
                }
            }
        }

        return null;
    }

    /**
     * A share as `ContrastRule` reads it; the rule itself reports one it cannot read.
     */
    private static function share(?string $value, float $default): float
    {
        if (null === $value || 1 !== preg_match('/^\d*\.?\d+%?\z/', $value)) {
            return $default;
        }

        return min(1.0, (float) $value / (str_ends_with($value, '%') ? 100 : 1));
    }
}
