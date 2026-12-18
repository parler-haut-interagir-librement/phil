<?php

declare(strict_types=1);

namespace Phil\Geo\Tests\Unit\Privacy;

use Phil\Geo\Coordinates;
use Phil\Geo\Distance;
use Phil\Geo\Exception\InvalidCoordinates;
use Phil\Geo\Privacy\PrivacyZone;
use Phil\Geo\Privacy\PrivacyZones;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(PrivacyZone::class)]
#[CoversClass(PrivacyZones::class)]
#[CoversClass(InvalidCoordinates::class)]
final class PrivacyZoneTest extends TestCase
{
    private const string SECRET = 'a secret of the application';

    public function testTheZoneHidesThePlaceWithoutBeingCentredOnIt(): void
    {
        $home = Coordinates::of(45.5017, -73.5673);
        $zone = PrivacyZone::around($home, Distance::meters(400), self::SECRET);
        $offset = $zone->center->distanceTo($home)->meters;

        self::assertSame(400.0, $zone->radius->meters);
        self::assertTrue($zone->hides($home));
        self::assertGreaterThan(1, $offset, 'The middle is moved off the place.');
        self::assertLessThanOrEqual(200, $offset, 'The place stays half a radius inside.');
        self::assertEquals($zone, PrivacyZone::around($home, Distance::meters(400), self::SECRET), 'The same place and secret give the same zone.');
        self::assertNotEquals($zone, PrivacyZone::around($home, Distance::meters(400), 'another secret, as long'));
        self::assertEqualsWithDelta(45.50173, $zone->center->latitude, 0.0001);
        self::assertEqualsWithDelta(-73.56672, $zone->center->longitude, 0.00001);
    }

    public function testEveryPositionWithinTheRadiusOfTheMiddleIsHiddenAndNoOther(): void
    {
        $zone = PrivacyZone::of(Coordinates::of(45.5, -73.6), Distance::meters(400));

        foreach ([0, 90, 180, 270] as $bearing) {
            self::assertTrue($zone->hides($zone->center->moved($bearing, Distance::meters(399.9))), (string) $bearing);
            self::assertFalse($zone->hides($zone->center->moved($bearing, Distance::meters(400.1))), (string) $bearing);
        }

        self::assertTrue($zone->hides($zone->center));
    }

    public function testTheEdgeIsHidden(): void
    {
        $center = Coordinates::of(0.0, 0.0);
        $edge = Coordinates::of(0.0, 0.001);
        $zone = PrivacyZone::of($center, $center->distanceTo($edge));

        self::assertTrue($zone->hides($edge));
        self::assertFalse($zone->hides(Coordinates::of(0.0, 0.0010001)));
    }

    #[DataProvider('radii')]
    public function testARadiusOutOfItsBoundsIsRefused(float $meters): void
    {
        $this->expectExceptionObject(InvalidCoordinates::zone($meters, 100.0, 50_000.0));

        PrivacyZone::of(Coordinates::of(0.0, 0.0), Distance::meters($meters));
    }

    /**
     * @return iterable<string, array{float}>
     */
    public static function radii(): iterable
    {
        yield 'too small' => [99.99];
        yield 'too large' => [50_000.01];
    }

    public function testTheBoundsAreAccepted(): void
    {
        self::assertSame(100.0, PrivacyZone::of(Coordinates::of(0.0, 0.0), Distance::meters(100))->radius->meters);
        self::assertSame(50_000.0, PrivacyZone::around(Coordinates::of(0.0, 0.0), Distance::meters(50_000), self::SECRET)->radius->meters);
    }

    public function testTheRadiusIsCheckedBeforeTheZoneIsMoved(): void
    {
        $this->expectExceptionObject(InvalidCoordinates::zone(60_000, 100.0, 50_000.0));

        PrivacyZone::around(Coordinates::of(0.0, 0.0), Distance::meters(60_000), self::SECRET);
    }

    public function testAShortSecretIsRefused(): void
    {
        self::assertInstanceOf(PrivacyZone::class, PrivacyZone::around(Coordinates::of(0.0, 0.0), Distance::meters(400), str_repeat('s', 16)));

        $this->expectExceptionObject(InvalidCoordinates::secret(16));

        PrivacyZone::around(Coordinates::of(0.0, 0.0), Distance::meters(400), str_repeat('s', 15));
    }

    public function testASetHidesWhatAnyOfItsZonesHides(): void
    {
        $montreal = PrivacyZone::of(Coordinates::of(45.5, -73.6), Distance::meters(400));
        $quebec = PrivacyZone::of(Coordinates::of(46.8, -71.2), Distance::meters(400));
        $zones = PrivacyZones::of($montreal, $quebec);
        $outside = Coordinates::of(45.6, -73.6);

        self::assertCount(2, $zones);
        self::assertTrue($zones->hides($montreal->center));
        self::assertTrue($zones->hides($quebec->center));
        self::assertFalse($zones->hides($outside));
        self::assertSame([$outside, $outside], iterator_to_array($zones->visible([$quebec->center, $outside, $montreal->center, $outside]), false));
        self::assertCount(0, PrivacyZones::none());
        self::assertFalse(PrivacyZones::none()->hides($outside));
    }

    public function testASetHoldsAThousandZonesAtMost(): void
    {
        $zone = PrivacyZone::of(Coordinates::of(0.0, 0.0), Distance::meters(400));

        self::assertCount(1000, PrivacyZones::of(...array_fill(0, 1000, $zone)));

        $this->expectExceptionObject(InvalidCoordinates::zones(1000));

        PrivacyZones::of(...array_fill(0, 1001, $zone));
    }

    public function testTheMessages(): void
    {
        self::assertSame('A privacy zone has a radius of 100 to 50000 meters; 5 is not.', InvalidCoordinates::zone(5, 100, 50_000)->getMessage());
        self::assertSame('The secret that places a privacy zone holds 16 bytes at least.', InvalidCoordinates::secret(16)->getMessage());
        self::assertSame('A set holds 1000 privacy zones at most.', InvalidCoordinates::zones(1000)->getMessage());
    }
}
