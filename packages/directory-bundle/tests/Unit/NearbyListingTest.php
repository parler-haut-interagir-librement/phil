<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Tests\Unit;

use Phil\ContentBundle\Application\Publication\PublishedContent;
use Phil\DirectoryBundle\Application\NearbyListing;
use Phil\Geo\Coordinates;
use Phil\Geo\Distance;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversClass(NearbyListing::class)]
final class NearbyListingTest extends TestCase
{
    public function testAListingAtTheVeryDistanceIsWithinIt(): void
    {
        $listing = new ReflectionClass(PublishedContent::class)->newInstanceWithoutConstructor();
        $near = new NearbyListing($listing, Coordinates::of(45.5, -73.5), Distance::kilometers(10));

        self::assertSame([true, true, false], [$near->isWithin(Distance::kilometers(11)), $near->isWithin(Distance::kilometers(10)), $near->isWithin(Distance::kilometers(9))]);
        self::assertTrue(new NearbyListing($listing, Coordinates::of(45.5, -73.5))->isWithin(Distance::kilometers(1)), 'Nobody said from where.');
    }
}
