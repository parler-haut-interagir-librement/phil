<?php

declare(strict_types=1);

namespace Phil\WalletPasses;

use Phil\WalletPasses\Exception\PassRefused;

/**
 * An opaque sRGB color, written as each wallet wants it.
 */
final readonly class Color
{
    /** The contrast WCAG 2.2 asks between a text and its background, level AA. */
    public const float MIN_CONTRAST = 4.5;

    private function __construct(
        public int $red,
        public int $green,
        public int $blue,
    ) {
    }

    /**
     * @throws PassRefused when the color is not written `#rrggbb`
     */
    public static function fromHex(string $hex): self
    {
        if (1 !== preg_match('/^#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/Di', $hex, $parts)) {
            throw PassRefused::because('A color is written "#rrggbb".');
        }

        return new self((int) hexdec($parts[1]), (int) hexdec($parts[2]), (int) hexdec($parts[3]));
    }

    public function toHex(): string
    {
        return \sprintf('#%02x%02x%02x', $this->red, $this->green, $this->blue);
    }

    public function toRgb(): string
    {
        return \sprintf('rgb(%d, %d, %d)', $this->red, $this->green, $this->blue);
    }

    /**
     * The contrast ratio of WCAG 2.2, from 1 to 21, the same both ways.
     */
    public function contrastWith(self $other): float
    {
        $luminances = [$this->luminance(), $other->luminance()];

        return (max($luminances) + 0.05) / (min($luminances) + 0.05);
    }

    private function luminance(): float
    {
        $linear = static function (int $channel): float {
            $value = $channel / 255;

            return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        };

        return 0.2126 * $linear($this->red) + 0.7152 * $linear($this->green) + 0.0722 * $linear($this->blue);
    }
}
