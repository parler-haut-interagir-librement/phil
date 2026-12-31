<?php

declare(strict_types=1);

namespace Phil\Almanac\Astronomy;

use DateTimeImmutable;
use Phil\Almanac\Place;

/**
 * The Sun and the Moon as a place sees them: their directions and distances from the place itself, not from the
 * Earth's centre, by chapters 11 (the place on the flattened Earth), 12 (sidereal time) and 13 of Jean Meeus,
 * *Astronomical Algorithms* (2nd ed.). A vector is `[x, y, z]` in equatorial radii of the Earth, the z axis to the
 * north pole and the x axis to the equinox.
 *
 * @phpstan-type Vector array{float, float, float}
 *
 * @internal
 */
final readonly class Vantage
{
    /** The polar radius of the Earth over its equatorial one. */
    private const float FLATTENED = 0.99664719;

    private const float EARTH_RADIUS_KM = 6378.14;

    /** An astronomical unit in Earth radii: the Sun's parallax is 8.794″. */
    private const float ASTRONOMICAL_UNIT = 23454.8;

    /** 2000 January 1, 12:00 UTC, from which sidereal time is counted. */
    private const int J2000 = 946728000;

    private float $latitude;

    /** The place's distances from the Earth's axis and from the plane of the equator. */
    private float $fromAxis;

    private float $fromEquator;

    public function __construct(
        private Place $place,
    ) {
        $this->latitude = deg2rad($place->latitude);
        $u = atan(self::FLATTENED * tan($this->latitude));
        $this->fromAxis = cos($u);
        $this->fromEquator = self::FLATTENED * sin($u);
    }

    /**
     * @return Vector
     */
    public function sun(DateTimeImmutable $at): array
    {
        $jde = JulianDay::fromUtc($at);

        return $this->seen($at, $this->equatorial($jde, Sun::longitude($jde), 0, Sun::distance($jde) * self::ASTRONOMICAL_UNIT));
    }

    /**
     * @return Vector
     */
    public function moon(DateTimeImmutable $at): array
    {
        $jde = JulianDay::fromUtc($at);
        [$longitude, $latitude, $distance] = Moon::position($jde);

        return $this->seen($at, $this->equatorial($jde, $longitude + Sun::nutation($jde), $latitude, $distance / self::EARTH_RADIUS_KM));
    }

    /**
     * Whether the upper limb of the Sun or of the Moon is above a sea horizon, as sunrise and sunset are read.
     *
     * @param Vector $body
     */
    public function isUp(DateTimeImmutable $at, array $body): bool
    {
        $sidereal = $this->sidereal($at);
        $towardsZenith = $body[0] * cos($this->latitude) * cos($sidereal) + $body[1] * cos($this->latitude) * sin($sidereal) + $body[2] * sin($this->latitude);

        return $towardsZenith / self::distance($body) > sin(deg2rad(SunTimes::HORIZON));
    }

    /**
     * The angle between two bodies, in radians: by its half, precise when they are close.
     *
     * @param Vector $a
     * @param Vector $b
     */
    public static function separation(array $a, array $b): float
    {
        $toA = self::distance($a);
        $toB = self::distance($b);

        return 2 * asin(self::distance([$a[0] / $toA - $b[0] / $toB, $a[1] / $toA - $b[1] / $toB, $a[2] / $toA - $b[2] / $toB]) / 2);
    }

    /**
     * @param Vector $body
     */
    public static function distance(array $body): float
    {
        return sqrt($body[0] ** 2 + $body[1] ** 2 + $body[2] ** 2);
    }

    /**
     * @return Vector from the Earth's centre
     */
    private function equatorial(float $jde, float $longitude, float $latitude, float $distance): array
    {
        $obliquity = deg2rad(Sun::obliquity($jde));
        $x = cos(deg2rad($latitude)) * cos(deg2rad($longitude));
        $y = cos(deg2rad($latitude)) * sin(deg2rad($longitude));
        $z = sin(deg2rad($latitude));

        return [
            $distance * $x,
            $distance * ($y * cos($obliquity) - $z * sin($obliquity)),
            $distance * ($y * sin($obliquity) + $z * cos($obliquity)),
        ];
    }

    /**
     * @param Vector $body from the Earth's centre
     *
     * @return Vector from the place
     */
    private function seen(DateTimeImmutable $at, array $body): array
    {
        $sidereal = $this->sidereal($at);

        return [
            $body[0] - $this->fromAxis * cos($sidereal),
            $body[1] - $this->fromAxis * sin($sidereal),
            $body[2] - $this->fromEquator,
        ];
    }

    /**
     * The place's sidereal time, in radians.
     */
    private function sidereal(DateTimeImmutable $at): float
    {
        $days = ($at->getTimestamp() - self::J2000) / 86400;
        $t = $days / 36525;

        return deg2rad(fmod(280.46061837 + 360.98564736629 * $days + 0.000387933 * $t * $t + $this->place->longitude, 360));
    }
}
