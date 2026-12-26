<?php

declare(strict_types=1);

namespace Phil\ShoppableImages;

use Phil\ShoppableImages\Exception\InvalidShoppableImage;

/**
 * Where a hotspot sits on its image, in hundredths of a percent of its width and height from the top left corner:
 * a point placed this way follows the image when it is resized, and integers keep two positions equal when they are.
 */
final readonly class Position
{
    private const int WHOLE = 10_000;

    /**
     * @throws InvalidShoppableImage outside the image
     */
    public function __construct(
        public int $x,
        public int $y,
    ) {
        if ($x < 0 || $x > self::WHOLE || $y < 0 || $y > self::WHOLE) {
            throw InvalidShoppableImage::because(\sprintf('A hotspot sits on its image, between 0 and %d hundredths of a percent; got %d, %d.', self::WHOLE, $x, $y));
        }
    }

    /**
     * The position an editor gives in percent, rounded to the hundredth.
     *
     * @throws InvalidShoppableImage outside the image
     */
    public static function percent(float $x, float $y): self
    {
        if (!is_finite($x) || !is_finite($y)) {
            throw InvalidShoppableImage::because('A hotspot sits on its image: its position is a finite number of percents.');
        }

        // Brought near the image first: a float too large for an int would otherwise be cast to any position.
        return new self((int) round(max(-1.0, min(101.0, $x)) * 100), (int) round(max(-1.0, min(101.0, $y)) * 100));
    }

    /**
     * The CSS length of the distance from the left edge, such as `12.5%`.
     */
    public function left(): string
    {
        return $this->css($this->x);
    }

    /**
     * The CSS length of the distance from the top edge, such as `40%`.
     */
    public function top(): string
    {
        return $this->css($this->y);
    }

    private function css(int $hundredths): string
    {
        $fraction = $hundredths % 100;
        if (0 === $fraction) {
            return \sprintf('%d%%', intdiv($hundredths, 100));
        }

        return rtrim(\sprintf('%d.%02d', intdiv($hundredths, 100), $fraction), '0').'%';
    }
}
