<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Domain\Media;

/**
 * How the pixels of a file are turned to show the picture upright, by the values of the `Orientation` tag of EXIF
 * (CIPA DC-008, 4.6.5.1): a phone keeps its photos as its sensor read them and notes there how it was held. Each case
 * is a mirror, left for right, then a rotation.
 */
enum Orientation: int
{
    case Upright = 1;
    case Mirrored = 2;
    case HalfTurn = 3;
    case MirroredHalfTurn = 4;
    case MirroredCounterClockwise = 5;
    case Clockwise = 6;
    case MirroredClockwise = 7;
    case CounterClockwise = 8;

    /**
     * Whether left and right are exchanged, before the rotation.
     */
    public function mirrors(): bool
    {
        return match ($this) {
            self::Mirrored, self::MirroredHalfTurn, self::MirroredCounterClockwise, self::MirroredClockwise => true,
            default => false,
        };
    }

    /**
     * The degrees of the clockwise rotation.
     *
     * @return 0|90|180|270
     */
    public function degrees(): int
    {
        return match ($this) {
            self::Upright, self::Mirrored => 0,
            self::Clockwise, self::MirroredClockwise => 90,
            self::HalfTurn, self::MirroredHalfTurn => 180,
            self::CounterClockwise, self::MirroredCounterClockwise => 270,
        };
    }

    /**
     * Whether the width of the file is the height of the picture.
     */
    public function swapsSides(): bool
    {
        return 1 === $this->degrees() / 90 % 2;
    }

    /**
     * The width and height of the upright picture from those of the file, and the reverse; `null` stays unknown.
     *
     * @template TSide of ?int
     *
     * @param TSide $width
     * @param TSide $height
     *
     * @return array{TSide, TSide}
     */
    public function size(?int $width, ?int $height): array
    {
        return $this->swapsSides() ? [$height, $width] : [$width, $height];
    }

    /**
     * Where a point of the file, from 0 to 1 across and down, is on the upright picture.
     *
     * @return array{float, float}
     */
    public function point(float $x, float $y): array
    {
        $x = $this->mirrors() ? 1 - $x : $x;

        return match ($this->degrees()) {
            0 => [$x, $y],
            90 => [1 - $y, $x],
            180 => [1 - $x, 1 - $y],
            270 => [$y, 1 - $x],
        };
    }

    /**
     * The area of the file that shows an area of the upright picture, as its left, top, width and height.
     *
     * @param int $pictureWidth  the width of the upright picture
     * @param int $pictureHeight its height
     *
     * @return array{int, int, int, int}
     */
    public function storedArea(int $left, int $top, int $width, int $height, int $pictureWidth, int $pictureHeight): array
    {
        $right = $pictureWidth - $left - $width;
        $bottom = $pictureHeight - $top - $height;
        [$storedLeft, $storedRight, $storedTop] = match ($this->degrees()) {
            0 => [$left, $right, $top],
            90 => [$top, $bottom, $right],
            180 => [$right, $left, $bottom],
            270 => [$bottom, $top, $left],
        };

        return [$this->mirrors() ? $storedRight : $storedLeft, $storedTop, ...$this->size($width, $height)];
    }
}
