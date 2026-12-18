<?php

declare(strict_types=1);

namespace Phil\Geo\Tests\Unit;

use Phil\Geo\BoundingBox;
use Phil\Geo\Coordinates;
use Phil\Geo\Distance;
use Phil\Geo\Exception\InvalidCoordinates;
use Phil\Geo\Radius;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Radius::class)]
#[CoversClass(InvalidCoordinates::class)]
final class RadiusTest extends TestCase
{
    public function testThePlacesWithinTheDistanceComeNearestFirst(): void
    {
        $montreal = Coordinates::of(45.5017, -73.5673);
        $radius = Radius::around($montreal, Distance::kilometers(10));
        $far = ['name' => 'far', 'at' => $montreal->moved(0, Distance::meters(9_000))];
        $near = ['name' => 'near', 'at' => $montreal->moved(90, Distance::meters(1_000))];
        $twin = ['name' => 'twin', 'at' => $montreal->moved(270, Distance::meters(1_500))];
        $outside = ['name' => 'outside', 'at' => $montreal->moved(45, Distance::meters(10_100))];
        $corner = ['name' => 'corner', 'at' => $montreal->moved(45, Distance::meters(13_000))];

        self::assertEquals(BoundingBox::around($montreal, Distance::kilometers(10)), $radius->box);
        self::assertTrue($radius->box->contains($corner['at']), 'In the box, out of the circle.');
        self::assertSame(
            ['near', 'twin', 'far'],
            array_column($radius->filter([$far, $outside, $near, $corner, $twin], static fn (array $place): Coordinates => $place['at']), 'name'),
        );
        self::assertSame([$montreal], $radius->filter([$outside['at'], $montreal]));
        $first = ['name' => 'first', 'at' => $montreal];
        $second = ['name' => 'second', 'at' => $montreal];
        self::assertSame(['second', 'first'], array_column($radius->filter([$second, $first], static fn (array $place): Coordinates => $place['at']), 'name'), 'At the same distance, in their order.');
        self::assertSame([], $radius->filter([]));
    }

    public function testThePointsOnTheCircleAreWithin(): void
    {
        $center = Coordinates::of(0.0, 0.0);
        $edge = Coordinates::of(0.0, 1.0);
        $radius = Radius::around($center, $center->distanceTo($edge));

        self::assertTrue($radius->contains($edge));
        self::assertSame([$edge], $radius->filter([$edge]));
        self::assertTrue($radius->contains($center));
        self::assertFalse($radius->contains(Coordinates::of(0.0, 1.0001)));
        self::assertFalse($radius->contains(Coordinates::of(0.7072, 0.7072)), 'In the box, out of the circle.');
        self::assertTrue($radius->box->contains(Coordinates::of(0.7072, 0.7072)));
    }

    public function testHalfTheCircumferenceTakesTheWholeEarth(): void
    {
        $radius = Radius::around(Coordinates::of(45.5, -73.6), Distance::meters(Radius::MAX_METERS));

        self::assertTrue($radius->contains(Coordinates::of(-45.5, 106.4)));
        self::assertEqualsWithDelta(20_015_114.44, $radius->distance->meters, 0.01);
    }

    public function testALongerDistanceIsRefused(): void
    {
        $this->expectExceptionObject(InvalidCoordinates::radius(Radius::MAX_METERS + 1, Radius::MAX_METERS));

        Radius::around(Coordinates::of(0.0, 0.0), Distance::meters(Radius::MAX_METERS + 1));
    }

    public function testAnItemWithoutCoordinatesIsRefused(): void
    {
        $this->expectExceptionObject(InvalidCoordinates::item());

        Radius::around(Coordinates::of(0.0, 0.0), Distance::meters(10))->filter(['here']);
    }

    public function testTheMessages(): void
    {
        self::assertSame('A radius is 20015087 meters at most; 20015088 is not.', InvalidCoordinates::radius(20_015_088, 20_015_087)->getMessage());
        self::assertSame('An item filtered by a radius is, or is given, coordinates.', InvalidCoordinates::item()->getMessage());
    }
}
