<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Override;
use Phil\Listings\Criteria;
use Phil\Listings\Criterion;
use Phil\Listings\Exception\ForbiddenTransition;
use Phil\Listings\Exception\ResponseRefused;
use Phil\Listings\KindPolicies;
use Phil\Listings\KindPolicy;
use Phil\Listings\Listing;
use Phil\Listings\ListingId;
use Phil\Listings\ListingKind;
use Phil\Listings\ListingStatus;
use Phil\Listings\Location;
use Phil\Listings\MemberId;
use Phil\Listings\Moderation;
use Phil\Listings\Responder;
use Phil\Listings\Response;
use Phil\Listings\ResponseId;
use Phil\Listings\ResponseStatus;
use Phil\Listings\Title;
use Phil\MatchmakingBundle\Application\LazyAge;
use Phil\MatchmakingBundle\Application\Matchmaking;
use Phil\MatchmakingBundle\Application\SweepResult;
use Phil\MatchmakingBundle\Domain\AcceptanceMode;
use Phil\MatchmakingBundle\Domain\Contract\PartnerListings;
use Phil\MatchmakingBundle\Domain\Event\IntroductionEnded;
use Phil\MatchmakingBundle\Domain\Event\ListingExpiresSoon;
use Phil\MatchmakingBundle\Domain\Event\PartnersIntroduced;
use Phil\MatchmakingBundle\Domain\Exception\IdentifierTaken;
use Phil\MatchmakingBundle\Domain\Exception\InvalidQuery;
use Phil\MatchmakingBundle\Domain\Exception\ParticipationRefused;
use Phil\MatchmakingBundle\Domain\Exception\UnknownListing;
use Phil\MatchmakingBundle\Domain\Introduction;
use Phil\MatchmakingBundle\Domain\PartnerMatch;
use Phil\MatchmakingBundle\Domain\PartnerQuery;
use Phil\MatchmakingBundle\Domain\PlacePreference;
use Phil\MatchmakingBundle\Infrastructure\Memory\InMemoryPartnerListings;
use Phil\MatchmakingBundle\Infrastructure\Memory\InMemoryResponses;
use Phil\MatchmakingBundle\Tests\Unit\Fixture\LooseListings;
use Phil\MatchmakingBundle\Tests\Unit\Fixture\Members;
use Phil\MatchmakingBundle\Tests\Unit\Fixture\RecordingEvents;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(Matchmaking::class)]
#[CoversClass(LazyAge::class)]
#[CoversClass(SweepResult::class)]
#[CoversClass(Introduction::class)]
#[CoversClass(PartnersIntroduced::class)]
#[CoversClass(IntroductionEnded::class)]
#[CoversClass(ListingExpiresSoon::class)]
#[CoversClass(ParticipationRefused::class)]
#[CoversClass(UnknownListing::class)]
#[CoversClass(IdentifierTaken::class)]
#[UsesClass(PartnerMatch::class)]
#[UsesClass(PartnerQuery::class)]
#[UsesClass(PlacePreference::class)]
#[UsesClass(InMemoryPartnerListings::class)]
#[UsesClass(InMemoryResponses::class)]
final class MatchmakingTest extends TestCase
{
    private MockClock $clock;

    private KindPolicy $policy;

    private InMemoryPartnerListings $listings;

    private InMemoryResponses $responses;

    private Members $members;

    private RecordingEvents $events;

    private Matchmaking $matchmaking;

    #[Override]
    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-12-09T12:00:00Z');
        $this->policy = KindPolicy::of(ListingKind::of('partners'), lifetimeDays: 30, reminderDays: 3);
        $this->listings = new InMemoryPartnerListings();
        $this->responses = new InMemoryResponses();
        $this->members = new Members();
        $this->events = new RecordingEvents();
        $this->matchmaking = $this->matchmaking($this->listings);
    }

    public function testADraftIsSavedForItsAuthorOnly(): void
    {
        $listing = $this->matchmaking->draft(ListingId::of('L-1'), MemberId::of('ann'), Title::of('Players wanted'), Criteria::of(), Location::online(), 16);

        self::assertSame(ListingStatus::Draft, $listing->status);
        self::assertSame(16, $listing->minimumAge);
        self::assertSame($this->clock->now()->getTimestamp(), $listing->createdAt->getTimestamp());
        self::assertSame($listing, $this->listings->get(ListingId::of('L-1')));
    }

    #[TestWith(['ann'])]
    #[TestWith(['bob'])]
    public function testADraftNeverReplacesAListingNorItsAcceptance(string $author): void
    {
        $first = $this->matchmaking->draft(ListingId::of('L-1'), MemberId::of('ann'), Title::of('Players wanted'), Criteria::of(), Location::online(), null, AcceptanceMode::Application);

        try {
            $this->matchmaking->draft(ListingId::of('L-1'), MemberId::of($author), Title::of('Mine now'), Criteria::of(), Location::online(), null, AcceptanceMode::Instant);
            self::fail('A draft took the identifier of another.');
        } catch (IdentifierTaken $identifierTaken) {
            self::assertSame('The identifier "L-1" is already taken.', $identifierTaken->getMessage());
        }

        self::assertSame($first, $this->listings->get(ListingId::of('L-1')));
        self::assertSame(AcceptanceMode::Application, $this->matchmaking->acceptanceOf(ListingId::of('L-1')));
    }

    public function testAMemberRefusedTakesNoPartInDrafting(): void
    {
        $this->members->refused = ['kid'];

        try {
            $this->matchmaking->draft(ListingId::of('L-1'), MemberId::of('kid'), Title::of('Players wanted'), Criteria::of(), Location::online());
            self::fail('A member refused drafted a search.');
        } catch (ParticipationRefused $participationRefused) {
            self::assertSame('The member "kid" may not take part in matchmaking.', $participationRefused->getMessage());
        }

        self::assertNull($this->listings->get(ListingId::of('L-1')));
    }

    public function testASubmittedSearchIsPublishedUntilItsExpiry(): void
    {
        $this->draft('L-1', 'ann');

        $listing = $this->matchmaking->submit(ListingId::of('L-1'));

        self::assertSame(ListingStatus::Published, $listing->status);
        self::assertEquals(new DateTimeImmutable('2027-01-08T12:00:00Z'), $listing->expiresAt);
        self::assertSame($listing, $this->listings->get(ListingId::of('L-1')));
    }

    public function testAnAuthorNoLongerAllowedNeitherSubmitsNorEditsNorExtends(): void
    {
        $this->post('L-1', 'ann');
        $this->members->refused = ['ann'];
        $id = ListingId::of('L-1');

        foreach ([
            fn (): Listing => $this->matchmaking->submit($id),
            fn (): Listing => $this->matchmaking->edit($id, Title::of('Other'), Criteria::of(), Location::online()),
            fn (): Listing => $this->matchmaking->extend($id),
        ] as $step) {
            try {
                $step();
                self::fail('An author no longer allowed changed their search.');
            } catch (ParticipationRefused) {
            }
        }

        self::assertSame('Players wanted', $this->listings->get($id)?->title->value);
    }

    public function testAnAuthorEditsTheirSearch(): void
    {
        $this->post('L-1', 'ann');

        $listing = $this->matchmaking->edit(ListingId::of('L-1'), Title::of('Two players wanted'), Criteria::of([Criterion::flag('beginners', true)]), Location::area('Laval'), 18);

        self::assertSame('Two players wanted', $listing->title->value);
        self::assertSame(18, $listing->minimumAge);
        self::assertSame('Laval', $listing->location->area);
        self::assertSame($listing, $this->listings->get(ListingId::of('L-1')));
    }

    public function testAnAuthorExtendsTheirSearch(): void
    {
        $this->post('L-1', 'ann');

        $listing = $this->matchmaking->extend(ListingId::of('L-1'));

        self::assertSame(1, $listing->extensions);
        self::assertSame($listing, $this->listings->get(ListingId::of('L-1')));
    }

    public function testAModeratedSearchEditedOnceExpiredIsNotExtendedBeforeAModeratorReadsIt(): void
    {
        $this->policy = KindPolicy::of(ListingKind::of('partners'), moderation: Moderation::BeforePublication);
        $this->matchmaking = $this->matchmaking($this->listings);
        $id = ListingId::of('L-1');
        $this->draft('L-1', 'ann');
        $this->listings->save($this->matchmaking->submit($id)->approve($this->policy, $this->clock->now()));
        $this->clock->modify('+31 days');
        $this->matchmaking->sweep();

        self::assertSame(ListingStatus::PendingReview, $this->matchmaking->edit($id, Title::of('Unread'), Criteria::of(), Location::online())->status);

        $this->expectException(ForbiddenTransition::class);

        $this->matchmaking->extend($id);
    }

    public function testAnAuthorClosesTheirSearchEvenOnceNoLongerAllowed(): void
    {
        $this->post('L-1', 'ann');
        $this->members->refused = ['ann'];

        $listing = $this->matchmaking->close(ListingId::of('L-1'));

        self::assertSame(ListingStatus::Closed, $listing->status);
        self::assertSame($listing, $this->listings->get(ListingId::of('L-1')));
    }

    public function testAListingNotStoredOrOfAnotherKindIsUnknown(): void
    {
        $other = KindPolicy::of(ListingKind::of('jobs'));
        $this->listings->save(Listing::draft(ListingId::of('J-1'), $other, MemberId::of('ann'), Title::of('A job'), Criteria::of(), Location::online(), null, $this->clock->now()));

        foreach (['J-1', 'L-404'] as $id) {
            try {
                $this->matchmaking->close(ListingId::of($id));
                self::fail('A listing that is no search for partners was closed.');
            } catch (UnknownListing $unknown) {
                self::assertSame(\sprintf('No search for partners has the identifier "%s".', $id), $unknown->getMessage());
            }
        }
    }

    public function testASearchFindsTheVisibleListingsThatMeetItNewestFirst(): void
    {
        $this->post('L-1', 'ann', [Criterion::choice('system', ['dnd5e', 'pf2e'])], Location::area('Montréal', '1 Main Street'));
        $this->clock->modify('+1 hour');
        $this->post('L-2', 'bob', [Criterion::choice('system', ['pf2e'])], Location::area('MONTRÉAL'));
        $this->post('L-3', 'cid', [Criterion::choice('system', ['coc'])], Location::area('Montréal'));
        $this->post('L-4', 'dan', [Criterion::choice('system', ['pf2e'])], Location::area('Laval'));
        $this->post('L-5', 'eve', [Criterion::choice('system', ['pf2e'])], Location::online());

        $found = $this->matchmaking->search(MemberId::of('zoe'), new PartnerQuery(Criteria::of([Criterion::choice('system', ['pf2e'])]), PlacePreference::near('montréal')));

        self::assertSame(['L-2', 'L-1'], $this->ids($found));
        self::assertNull($found[1]->location->exact);
        self::assertSame('Montréal', $found[1]->location->area);
    }

    public function testASearchOnlineOrNearFindsBoth(): void
    {
        $this->post('L-1', 'ann', [], Location::area('Laval'));
        $this->post('L-2', 'bob', [], Location::online());
        $this->post('L-3', 'cid', [], Location::area('Québec'));

        $found = $this->matchmaking->search(MemberId::of('zoe'), new PartnerQuery(Criteria::of(), PlacePreference::nearOrOnline('Laval')));

        self::assertEqualsCanonicalizing(['L-1', 'L-2'], $this->ids($found));
    }

    public function testASearchNeverFindsTheSearchersOwnNorABlockedAuthorsNorAnExpiredOne(): void
    {
        $this->post('L-1', 'zoe');
        $this->post('L-2', 'ann');
        $this->post('L-3', 'bob');
        $this->members->blocks = [['zoe', 'ann'], ['bob', 'zoe']];
        $this->clock->modify('+1 day');
        $this->post('L-4', 'cid');
        $this->post('L-5', 'dan');
        $this->matchmaking->close(ListingId::of('L-5'));

        self::assertSame(['L-4'], $this->ids($this->matchmaking->search(MemberId::of('zoe'), $this->anywhereOnline())));

        $this->clock->modify('+30 days');

        self::assertSame([], $this->matchmaking->search(MemberId::of('zoe'), $this->anywhereOnline()));
    }

    public function testASearchHonoursTheMinimumAgeAskingTheSearchersAgeOnceAndOnlyWhenNeeded(): void
    {
        $this->post('L-1', 'ann');

        self::assertSame(['L-1'], $this->ids($this->matchmaking->search(MemberId::of('zoe'), $this->anywhereOnline())));
        self::assertSame(0, $this->members->ageQuestions);

        $this->post('L-2', 'bob', [], Location::online(), 18);
        $this->post('L-3', 'cid', [], Location::online(), 16);

        self::assertSame(['L-1'], $this->ids($this->matchmaking->search(MemberId::of('zoe'), $this->anywhereOnline())), 'An unknown age meets no minimum age.');
        self::assertSame(1, $this->members->ageQuestions);

        $this->members->ages = ['zoe' => 16];

        self::assertEqualsCanonicalizing(['L-1', 'L-3'], $this->ids($this->matchmaking->search(MemberId::of('zoe'), $this->anywhereOnline())));
    }

    public function testASearchStopsAtItsLimit(): void
    {
        $this->post('L-1', 'ann');
        $this->post('L-2', 'bob');
        $this->post('L-3', 'cid');

        self::assertCount(2, $this->matchmaking->search(MemberId::of('zoe'), new PartnerQuery(Criteria::of(), PlacePreference::online(), 2)));
    }

    public function testASearcherRefusedFindsNothing(): void
    {
        $this->post('L-1', 'ann');
        $this->members->refused = ['kid'];

        $this->expectException(ParticipationRefused::class);

        $this->matchmaking->search(MemberId::of('kid'), $this->anywhereOnline());
    }

    public function testASearchChecksAgainWhatTheStoreReturns(): void
    {
        $this->post('L-1', 'ann', [], Location::area('Laval'));
        $this->post('L-2', 'bob');
        $this->post('L-3', 'cid');
        $this->matchmaking->close(ListingId::of('L-3'));
        $this->listings->save(Listing::draft(ListingId::of('J-1'), KindPolicy::of(ListingKind::of('jobs')), MemberId::of('dan'), Title::of('A job'), Criteria::of(), Location::online(), null, $this->clock->now())
            ->submit(KindPolicy::of(ListingKind::of('jobs')), $this->clock->now()));
        $matchmaking = $this->matchmaking($this->everything());

        self::assertSame(['L-2'], $this->ids($matchmaking->search(MemberId::of('zoe'), $this->anywhereOnline())));
    }

    public function testASearchReadsABoundedNumberOfListings(): void
    {
        for ($i = 0; $i < Matchmaking::MAX_SCANNED; ++$i) {
            $this->post('L-'.$i, 'ann', [Criterion::flag('beginners', false)]);
        }

        $this->clock->modify('-1 second');
        $this->post('L-last', 'bob', [Criterion::flag('beginners', true)]);
        $wanted = new PartnerQuery(Criteria::of([Criterion::flag('beginners', true)]), PlacePreference::online());

        self::assertSame([], $this->matchmaking->search(MemberId::of('zoe'), $wanted));

        $this->matchmaking->close(ListingId::of('L-0'));

        self::assertSame(['L-last'], $this->ids($this->matchmaking->search(MemberId::of('zoe'), $wanted)));
    }

    public function testAMemberRespondsAndTheAuthorAcceptsWhichIntroducesThem(): void
    {
        $this->post('L-1', 'ann');

        $response = $this->matchmaking->respond(ListingId::of('L-1'), ResponseId::of('R-1'), MemberId::of('zoe'));

        self::assertSame(ResponseStatus::Pending, $response->status);
        self::assertSame($response, $this->responses->get(ResponseId::of('R-1')));
        self::assertSame([], $this->events->dispatched);

        $introduction = $this->matchmaking->accept(ListingId::of('L-1'), $response);

        self::assertSame('L-1', $introduction->listing->value);
        self::assertSame('R-1', $introduction->response->value);
        self::assertSame('ann', $introduction->author->value);
        self::assertSame('zoe', $introduction->partner->value);
        self::assertSame(ResponseStatus::Accepted, $this->responses->get(ResponseId::of('R-1'))?->status);
        self::assertEquals([new PartnersIntroduced('L-1', 'R-1', 'ann', 'zoe')], $this->events->dispatched);
    }

    public function testAMemberRefusedNeitherRespondsNorIsIntroduced(): void
    {
        $this->post('L-1', 'ann');
        $this->members->refused = ['kid'];

        try {
            $this->matchmaking->respond(ListingId::of('L-1'), ResponseId::of('R-1'), MemberId::of('kid'));
            self::fail('A member refused responded.');
        } catch (ParticipationRefused) {
        }

        $response = $this->matchmaking->respond(ListingId::of('L-1'), ResponseId::of('R-2'), MemberId::of('zoe'));
        $this->members->refused = ['zoe'];

        try {
            $this->matchmaking->accept(ListingId::of('L-1'), $response);
            self::fail('A member whose consent was withdrawn was introduced.');
        } catch (ParticipationRefused) {
        }

        $this->members->refused = ['ann'];

        try {
            $this->matchmaking->accept(ListingId::of('L-1'), $response);
            self::fail('An author no longer allowed introduced a member.');
        } catch (ParticipationRefused) {
        }

        self::assertNull($this->responses->get(ResponseId::of('R-1')));
        self::assertSame(ResponseStatus::Pending, $this->responses->get(ResponseId::of('R-2'))?->status);
        self::assertSame([], $this->events->dispatched);
    }

    public function testTheRulesOfTheListingStillApply(): void
    {
        $this->post('L-1', 'ann');
        $this->members->blocks = [['ann', 'zoe']];

        $this->expectException(ResponseRefused::class);

        $this->matchmaking->respond(ListingId::of('L-1'), ResponseId::of('R-1'), MemberId::of('zoe'));
    }

    public function testAnAuthorDeclinesAResponse(): void
    {
        $this->post('L-1', 'ann');
        $response = $this->matchmaking->respond(ListingId::of('L-1'), ResponseId::of('R-1'), MemberId::of('zoe'));

        $declined = $this->matchmaking->decline(ListingId::of('L-1'), $response);

        self::assertSame(ResponseStatus::Declined, $declined->status);
        self::assertSame($declined, $this->responses->get(ResponseId::of('R-1')));
    }

    public function testWithdrawingAnAcceptedResponseEndsTheIntroduction(): void
    {
        $this->post('L-1', 'ann');
        $pending = $this->matchmaking->respond(ListingId::of('L-1'), ResponseId::of('R-1'), MemberId::of('zoe'));
        $this->matchmaking->accept(ListingId::of('L-1'), $pending);
        $accepted = $this->responses->get(ResponseId::of('R-1'));
        self::assertInstanceOf(Response::class, $accepted);

        $withdrawn = $this->matchmaking->withdraw($accepted);

        self::assertSame(ResponseStatus::Withdrawn, $withdrawn->status);
        self::assertSame($withdrawn, $this->responses->get(ResponseId::of('R-1')));
        self::assertEquals(new IntroductionEnded('L-1', 'R-1', 'ann', 'zoe'), $this->events->dispatched[1]);
    }

    public function testWithdrawingAPendingResponseIntroducedNobody(): void
    {
        $this->post('L-1', 'ann');
        $pending = $this->matchmaking->respond(ListingId::of('L-1'), ResponseId::of('R-1'), MemberId::of('zoe'));

        self::assertSame(ResponseStatus::Withdrawn, $this->matchmaking->withdraw($pending)->status);
        self::assertSame([], $this->events->dispatched);
    }

    public function testTheSweepExpiresAndRemindsOnce(): void
    {
        $this->post('L-1', 'ann');
        $this->clock->modify('+2 days');
        $this->post('L-2', 'bob');
        $this->clock->modify('+3 days');
        $this->post('L-3', 'cid');
        $this->clock->modify('+26 days');

        $result = $this->matchmaking->sweep();

        self::assertSame(1, $result->expired);
        self::assertSame(1, $result->reminded);
        self::assertSame(ListingStatus::Expired, $this->listings->get(ListingId::of('L-1'))?->status);
        self::assertSame(ListingStatus::Published, $this->listings->get(ListingId::of('L-2'))?->status);
        self::assertEquals([new ListingExpiresSoon('L-2', 'bob', new DateTimeImmutable('2027-01-10T12:00:00Z'))], $this->events->dispatched);
        self::assertEquals(new SweepResult(0, 0), $this->matchmaking->sweep());
    }

    public function testTheSweepReadsNoMoreThanItsLimit(): void
    {
        $this->post('L-1', 'ann');
        $this->post('L-2', 'bob');
        $this->clock->modify('+31 days');

        self::assertSame(1, $this->matchmaking->sweep(1)->expired);
        self::assertSame(1, $this->matchmaking->sweep(Matchmaking::MAX_SWEEP)->expired);
    }

    public function testTheSweepReadsAHundredListingsByDefault(): void
    {
        for ($i = 0; $i <= 100; ++$i) {
            $this->post('L-'.$i, 'ann');
        }

        $this->clock->modify('+31 days');

        self::assertSame(100, $this->matchmaking->sweep()->expired);
    }

    public function testTheSweepLimitIsBounded(): void
    {
        foreach ([0, Matchmaking::MAX_SWEEP + 1] as $limit) {
            try {
                $this->matchmaking->sweep($limit);
                self::fail('A sweep read an unbounded number of listings.');
            } catch (InvalidQuery $invalid) {
                self::assertSame(\sprintf('A sweep reads 1 to 1000 listings; %d is out of bounds.', $limit), $invalid->getMessage());
            }
        }
    }

    private function matchmaking(PartnerListings $listings): Matchmaking
    {
        return new Matchmaking(
            $listings,
            $this->policy,
            new Responder(new KindPolicies([$this->policy]), $this->members, $this->members, $this->responses, $this->clock),
            $this->members,
            $this->members,
            $this->members,
            $this->events,
            $this->clock,
        );
    }

    private function draft(string $id, string $author): void
    {
        $this->matchmaking->draft(ListingId::of($id), MemberId::of($author), Title::of('Players wanted'), Criteria::of(), Location::online());
    }

    /**
     * @param list<Criterion> $criteria
     */
    private function post(string $id, string $author, array $criteria = [], ?Location $location = null, ?int $minimumAge = null): void
    {
        $this->matchmaking->draft(ListingId::of($id), MemberId::of($author), Title::of('Players wanted'), Criteria::of($criteria), $location ?? Location::online(), $minimumAge);
        $this->matchmaking->submit(ListingId::of($id));
    }

    private function anywhereOnline(): PartnerQuery
    {
        return new PartnerQuery(Criteria::of(), PlacePreference::online());
    }

    /**
     * @param list<PartnerMatch> $matches
     *
     * @return list<string>
     */
    private function ids(array $matches): array
    {
        return array_map(static fn (PartnerMatch $match): string => $match->listing->value, $matches);
    }

    /**
     * A store that narrows nothing, holding the listings of the test in the order given.
     */
    private function everything(): LooseListings
    {
        $loose = new LooseListings();

        foreach (['L-1', 'L-2', 'L-3', 'J-1'] as $id) {
            $listing = $this->listings->get(ListingId::of($id));

            if ($listing instanceof Listing) {
                $loose->save($listing);
            }
        }

        return $loose;
    }
}
