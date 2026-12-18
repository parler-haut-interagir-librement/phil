<?php

declare(strict_types=1);

namespace Phil\Geo\Exception;

use InvalidArgumentException;

/**
 * A latitude, a longitude, a distance, a bearing or a text that is not one, or a grid, a radius or a privacy zone out of
 * its bounds.
 */
final class InvalidCoordinates extends InvalidArgumentException implements GeoException
{
    public static function latitude(float $latitude): self
    {
        return new self(\sprintf('A latitude is -90 to 90 degrees; %s is not.', self::number($latitude)));
    }

    public static function longitude(float $longitude): self
    {
        return new self(\sprintf('A longitude is -180 to 180 degrees; %s is not.', self::number($longitude)));
    }

    public static function text(string $text): self
    {
        return new self(\sprintf('"%s" is not a "latitude,longitude" pair in decimal degrees.', $text));
    }

    public static function distance(float $meters): self
    {
        return new self(\sprintf('A distance is zero meters or more, and finite; %s is not.', self::number($meters)));
    }

    public static function precision(int $decimals): self
    {
        return new self(\sprintf('Coordinates keep 0 to 7 decimals; %d is refused.', $decimals));
    }

    public static function bearing(float $bearing): self
    {
        return new self(\sprintf('A bearing is a finite number of degrees; %s is not.', self::number($bearing)));
    }

    public static function cell(float $meters, float $min, float $max): self
    {
        return new self(\sprintf('A cell of a grid is %s to %s meters wide; %s is not.', self::number($min), self::number($max), self::number($meters)));
    }

    public static function radius(float $meters, float $max): self
    {
        return new self(\sprintf('A radius is %s meters at most; %s is not.', self::number($max), self::number($meters)));
    }

    public static function zone(float $meters, float $min, float $max): self
    {
        return new self(\sprintf('A privacy zone has a radius of %s to %s meters; %s is not.', self::number($min), self::number($max), self::number($meters)));
    }

    public static function secret(int $bytes): self
    {
        return new self(\sprintf('The secret that places a privacy zone holds %d bytes at least.', $bytes));
    }

    public static function item(): self
    {
        return new self('An item filtered by a radius is, or is given, coordinates.');
    }

    public static function zones(int $max): self
    {
        return new self(\sprintf('A set holds %d privacy zones at most.', $max));
    }

    /**
     * A float as a person reads it, `NAN` and `INF` included.
     */
    private static function number(float $value): string
    {
        if (is_nan($value)) {
            return 'NAN';
        }

        return is_infinite($value) ? (\INF === $value ? 'INF' : '-INF') : (string) $value;
    }
}
