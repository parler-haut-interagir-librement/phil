<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\Listings\Criteria;
use Phil\Listings\Criterion;
use Phil\Listings\KindPolicy;
use Phil\Listings\Listing;
use Phil\Listings\ListingId;
use Phil\Listings\ListingKind;
use Phil\Listings\Location;
use Phil\Listings\MemberId;
use Phil\Listings\Title;
use Phil\MatchmakingBundle\Domain\PartnerMatch;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PartnerMatch::class)]
final class PartnerMatchTest extends TestCase
{
    public function testAMatchShowsTheAreaWithoutTheExactPlace(): void
    {
        $at = new DateTimeImmutable('2026-12-09T12:00:00Z');
        $policy = KindPolicy::of(ListingKind::of('partners'));
        $criteria = Criteria::of([Criterion::range('players', 3, 5)]);
        $listing = Listing::draft(ListingId::of('L-1'), $policy, MemberId::of('ann'), Title::of('Players wanted'), $criteria, Location::area('Laval', '1 Main Street'), 16, $at)
            ->submit($policy, $at);

        $match = PartnerMatch::of($listing, MemberId::of('zoe'));

        self::assertSame('L-1', $match->listing->value);
        self::assertSame('Players wanted', $match->title->value);
        self::assertSame($criteria, $match->criteria);
        self::assertSame('Laval', $match->location->area);
        self::assertNull($match->location->exact);
        self::assertSame(16, $match->minimumAge);
        self::assertEquals(new DateTimeImmutable('2027-01-08T12:00:00Z'), $match->expiresAt);
    }
}
