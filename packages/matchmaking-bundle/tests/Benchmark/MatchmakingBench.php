<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Tests\Benchmark;

use Phil\Bench\Attribute\Groups;
use Phil\Listings\Criteria;
use Phil\Listings\Criterion;
use Phil\Listings\KindPolicies;
use Phil\Listings\KindPolicy;
use Phil\Listings\ListingId;
use Phil\Listings\ListingKind;
use Phil\Listings\Location;
use Phil\Listings\MemberId;
use Phil\Listings\Responder;
use Phil\Listings\Title;
use Phil\MatchmakingBundle\Application\Matchmaking;
use Phil\MatchmakingBundle\Domain\PartnerQuery;
use Phil\MatchmakingBundle\Domain\PlacePreference;
use Phil\MatchmakingBundle\Infrastructure\Memory\InMemoryPartnerListings;
use Phil\MatchmakingBundle\Infrastructure\Memory\InMemoryResponses;
use Phil\MatchmakingBundle\Tests\Unit\Fixture\Members;
use Phil\MatchmakingBundle\Tests\Unit\Fixture\RecordingEvents;
use Symfony\Component\Clock\MockClock;

/**
 * A search over a thousand visible listings in one area, on stores in memory, so that the bundle's own work shows:
 * the criteria, the place and the age of each listing read, up to the bound of one search.
 */
#[Groups('matchmaking')]
final readonly class MatchmakingBench
{
    private Matchmaking $matchmaking;

    private PartnerQuery $query;

    public function __construct()
    {
        $clock = new MockClock('2026-12-09T12:00:00Z');
        $policy = KindPolicy::of(ListingKind::of('partners'));
        $members = new Members();
        $members->ages = ['zoe' => 30];

        $this->matchmaking = new Matchmaking(new InMemoryPartnerListings(), $policy, new Responder(new KindPolicies([$policy]), $members, $members, new InMemoryResponses(), $clock), $members, $members, $members, new RecordingEvents(), $clock);

        for ($i = 0; $i < 1_000; ++$i) {
            $criteria = Criteria::of([Criterion::choice('system', [0 === $i % 10 ? 'pf2e' : 'dnd5e']), Criterion::range('players', 3, 5)]);
            $this->matchmaking->draft(ListingId::of('L-'.$i), MemberId::of('author-'.$i), Title::of('Players wanted'), $criteria, Location::area('Montréal'), 0 === $i % 2 ? 18 : null);
            $this->matchmaking->submit(ListingId::of('L-'.$i));
        }

        $this->query = new PartnerQuery(Criteria::of([Criterion::choice('system', ['pf2e']), Criterion::range('players', 4, 4)]), PlacePreference::near('montréal'), PartnerQuery::MAX_RESULTS);
    }

    public function benchSearch(): void
    {
        $this->matchmaking->search(MemberId::of('zoe'), $this->query);
    }
}
