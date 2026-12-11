<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Tests\Unit\Domain;

use Phil\Listings\Exception\InvalidListing;
use Phil\Listings\Location;
use Phil\MatchmakingBundle\Domain\PlacePreference;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PlacePreference::class)]
final class PlacePreferenceTest extends TestCase
{
    public function testOnlineAdmitsOnlineListingsOnly(): void
    {
        $online = PlacePreference::online();

        self::assertTrue($online->admits(Location::online()));
        self::assertFalse($online->admits(Location::area('Laval')));
        self::assertNull($online->area);
        self::assertNull($online->areaKey());
    }

    public function testNearAdmitsTheSameAreaWhateverItsCaseAndSpacing(): void
    {
        $near = PlacePreference::near("  montréal \n ");

        self::assertSame('montréal', $near->area);
        self::assertTrue($near->admits(Location::area('MONTRÉAL', '1 Main Street')));
        self::assertFalse($near->admits(Location::area('Laval')));
        self::assertFalse($near->admits(Location::online()));
        self::assertSame('montréal', $near->areaKey());
    }

    public function testNearOrOnlineAdmitsBoth(): void
    {
        $either = PlacePreference::nearOrOnline('Laval');

        self::assertTrue($either->admits(Location::area('laval')));
        self::assertTrue($either->admits(Location::online()));
        self::assertFalse($either->admits(Location::area('Québec')));
    }

    public function testTheKeyFoldsCase(): void
    {
        self::assertSame(PlacePreference::key('Straße'), PlacePreference::key('STRASSE'));
        self::assertSame(PlacePreference::key('Ville-Émard'), PlacePreference::key('VILLE-ÉMARD'));
    }

    public function testAnAreaIsAPlaceAListingCouldCarry(): void
    {
        $this->expectException(InvalidListing::class);

        PlacePreference::near(" \t ");
    }

    public function testAnAreaNearOrOnlineIsAPlaceAListingCouldCarry(): void
    {
        $this->expectException(InvalidListing::class);

        PlacePreference::nearOrOnline("\u{0007}");
    }
}
