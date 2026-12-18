<?php

declare(strict_types=1);

namespace Phil\Geo\Privacy;

use Phil\Geo\Coordinates;
use Phil\Geo\Distance;
use Phil\Geo\Exception\InvalidCoordinates;
use SensitiveParameter;

/**
 * A circle around a place to hide, a home most often: no position inside it is ever served.
 *
 * Built by `around()`, the circle is not centred on the place: a run of positions that stop at its edge would draw the
 * circle and give its middle away. The middle is moved by up to half the radius, on a bearing and by a length drawn
 * from an HMAC of the place, under a key derived from the application's secret: the same place and secret always give
 * the same circle, and the place stays at least half a radius inside it.
 */
final readonly class PrivacyZone
{
    public const float MIN_METERS = 100.0;

    public const float MAX_METERS = 50_000.0;

    public const int MIN_SECRET = 16;

    /** The label of the key derived from the secret, so that the secret's other uses never give the same hashes. */
    private const string KEY_LABEL = 'phil_geo.privacy_zone';

    private function __construct(
        public Coordinates $center,
        public Distance $radius,
    ) {
    }

    /**
     * A zone as stored: its middle, already moved off the place it hides, and its radius.
     *
     * @throws InvalidCoordinates when the radius is under 100 meters or over 50 kilometers
     */
    public static function of(Coordinates $center, Distance $radius): self
    {
        if ($radius->meters < self::MIN_METERS || $radius->meters > self::MAX_METERS) {
            throw InvalidCoordinates::zone($radius->meters, self::MIN_METERS, self::MAX_METERS);
        }

        return new self($center, $radius);
    }

    /**
     * The zone that hides a place, its middle moved off the place by the secret, the application's own.
     *
     * @throws InvalidCoordinates when the radius is out of its bounds, or the secret shorter than 16 bytes
     */
    public static function around(Coordinates $place, Distance $radius, #[SensitiveParameter] string $secret): self
    {
        if (\strlen($secret) < self::MIN_SECRET) {
            throw InvalidCoordinates::secret(self::MIN_SECRET);
        }

        $zone = self::of($place, $radius);
        $hash = hash_hmac('sha256', $place->toString(), hash_hkdf('sha256', $secret, 32, self::KEY_LABEL), true);

        return new self(
            $place->moved(360.0 * self::fraction(substr($hash, 0, 4)), Distance::meters($radius->meters / 2 * self::fraction(substr($hash, 4, 4)))),
            $zone->radius,
        );
    }

    /**
     * Whether a position is inside the zone, on its edge included.
     */
    public function hides(Coordinates $position): bool
    {
        return $this->center->distanceTo($position)->compare($this->radius) <= 0;
    }

    /**
     * Four bytes of the hash as a number from 0 up to, but not including, 1.
     */
    private static function fraction(string $bytes): float
    {
        /** @var array{1: int} $number four bytes always unpack to one integer */
        $number = unpack('N', $bytes);

        return $number[1] / 4_294_967_296;
    }
}
