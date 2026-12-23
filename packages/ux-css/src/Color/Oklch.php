<?php

declare(strict_types=1);

namespace Phil\UxCss\Color;

use Phil\UxCss\Exception\InvalidColor;

/**
 * A colour in OKLCH: a perceived lightness from 0 to 1, a chroma and a hue in degrees.
 *
 * The conversion to linear sRGB goes through OKLab with the matrices of its published definition; the relative
 * luminance is the one WCAG 2 reads, each channel clipped to the sRGB gamut first.
 */
final readonly class Oklch
{
    public function __construct(
        public float $lightness,
        public float $chroma,
        public float $hue,
        public float $alpha = 1.0,
    ) {
    }

    /**
     * Reads `oklch(0.4 0.12 195)`, `oklch(40% 0.12 195deg)` or `oklch(0.4 0.12 195 / 0.5)`.
     *
     * @throws InvalidColor
     */
    public static function fromCss(string $value): self
    {
        $number = '([+-]?(?:\d+\.?\d*|\.\d+))';

        if (1 !== preg_match('/^oklch\(\s*'.$number.'(%?)\s+'.$number.'\s+'.$number.'(?:deg)?\s*(?:\/\s*'.$number.'(%?)\s*)?\)$/iD', trim($value), $parts)) {
            throw InvalidColor::of($value);
        }

        $lightness = (float) $parts[1] / ('%' === $parts[2] ? 100 : 1);
        $alpha = '' === ($parts[5] ?? '') ? 1.0 : (float) $parts[5] / ('%' === ($parts[6] ?? '') ? 100 : 1);

        return new self($lightness, (float) $parts[3], (float) $parts[4], $alpha);
    }

    /**
     * `color-mix(in oklch, <this>, <other> <share>)`: the share of the other from 0 to 1, the hue by the shorter arc.
     */
    public function mixedWith(self $other, float $share): self
    {
        $arc = fmod($other->hue - $this->hue + 540.0, 360.0) - 180.0;

        return new self(
            $this->lightness + ($other->lightness - $this->lightness) * $share,
            $this->chroma + ($other->chroma - $this->chroma) * $share,
            $this->hue + $arc * $share,
            $this->alpha + ($other->alpha - $this->alpha) * $share,
        );
    }

    /**
     * The colour a screen shows for this one at an opacity over a backdrop, blended in sRGB as browsers do.
     */
    public function over(self $backdrop, float $opacity): self
    {
        $shown = [];

        foreach ($this->toLinearSrgb() as $index => $channel) {
            $shown[] = $this->decode($this->encode($channel) * $opacity + $this->encode($backdrop->toLinearSrgb()[$index]) * (1 - $opacity));
        }

        return $this->fromLinearSrgb($shown[0], $shown[1], $shown[2]);
    }

    /**
     * The red, green and blue of the colour in linear sRGB, unclipped: a channel outside 0…1 is outside the gamut.
     *
     * @return array{float, float, float}
     */
    public function toLinearSrgb(): array
    {
        $a = $this->chroma * cos(deg2rad($this->hue));
        $b = $this->chroma * sin(deg2rad($this->hue));

        $l = ($this->lightness + 0.3963377774 * $a + 0.2158037573 * $b) ** 3;
        $m = ($this->lightness - 0.1055613458 * $a - 0.0638541728 * $b) ** 3;
        $s = ($this->lightness - 0.0894841775 * $a - 1.2914855480 * $b) ** 3;

        return [
            4.0767416621 * $l - 3.3077115913 * $m + 0.2309699292 * $s,
            -1.2684380046 * $l + 2.6097574011 * $m - 0.3413193965 * $s,
            -0.0041960863 * $l - 0.7034186147 * $m + 1.7076147010 * $s,
        ];
    }

    /**
     * Whether a screen showing sRGB can show the colour, within a rounding tolerance.
     */
    public function isInSrgbGamut(float $tolerance = 0.0001): bool
    {
        return array_all($this->toLinearSrgb(), static fn (float $channel): bool => $channel >= -$tolerance && $channel <= 1 + $tolerance);
    }

    /**
     * The relative luminance of WCAG 2, from 0 for black to 1 for white.
     */
    public function relativeLuminance(): float
    {
        [$red, $green, $blue] = array_map(
            static fn (float $channel): float => max(0.0, min(1.0, $channel)),
            $this->toLinearSrgb(),
        );

        return 0.2126 * $red + 0.7152 * $green + 0.0722 * $blue;
    }

    /**
     * The contrast ratio of WCAG 2 between two colours, from 1 to 21, in either order.
     */
    public function contrastWith(self $other): float
    {
        $lighter = max($this->relativeLuminance(), $other->relativeLuminance());
        $darker = min($this->relativeLuminance(), $other->relativeLuminance());

        return ($lighter + 0.05) / ($darker + 0.05);
    }

    private function fromLinearSrgb(float $red, float $green, float $blue): self
    {
        $l = (0.4122214708 * $red + 0.5363325363 * $green + 0.0514459929 * $blue) ** (1 / 3);
        $m = (0.2119034982 * $red + 0.6806995451 * $green + 0.1073969566 * $blue) ** (1 / 3);
        $s = (0.0883024619 * $red + 0.2817188376 * $green + 0.6299787005 * $blue) ** (1 / 3);

        $a = 1.9779984951 * $l - 2.4285922050 * $m + 0.4505937099 * $s;
        $b = 0.0259040371 * $l + 0.7827717662 * $m - 0.8086757660 * $s;

        return new self(
            0.2104542553 * $l + 0.7936177850 * $m - 0.0040720468 * $s,
            hypot($a, $b),
            rad2deg(atan2($b, $a)),
        );
    }

    /**
     * A linear channel, clipped to the gamut, with the transfer function of sRGB.
     */
    private function encode(float $channel): float
    {
        $channel = max(0.0, min(1.0, $channel));

        return $channel <= 0.0031308 ? 12.92 * $channel : 1.055 * $channel ** (1 / 2.4) - 0.055;
    }

    private function decode(float $channel): float
    {
        return $channel <= 0.04045 ? $channel / 12.92 : (($channel + 0.055) / 1.055) ** 2.4;
    }
}
