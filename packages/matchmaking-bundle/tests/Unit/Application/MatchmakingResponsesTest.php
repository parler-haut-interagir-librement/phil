<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Override;
use Phil\Listings\Criteria;
use Phil\Listings\Criterion;
use Phil\Listings\Exception\ForbiddenTransition;
use Phil\Listings\KindPolicies;
use Phil\Listings\KindPolicy;
use Phil\Listings\ListingId;
use Phil\Listings\ListingKind;
use Phil\Listings\Location;
use Phil\Listings\MemberId;
use Phil\Listings\Responder;
use Phil\Listings\Response;
use Phil\Listings\ResponseId;
use Phil\Listings\ResponseStatus;
use Phil\Listings\Title;
use Phil\MatchmakingBundle\Application\LazyAge;
use Phil\MatchmakingBundle\Application\Matchmaking;
use Phil\MatchmakingBundle\Application\SweepResult;
use Phil\MatchmakingBundle\Domain\AcceptanceMode;
use Phil\MatchmakingBundle\Domain\Attendance;
use Phil\MatchmakingBundle\Domain\Contract\PartnerListings;
use Phil\MatchmakingBundle\Domain\Contract\ResponseTimeOptIns;
use Phil\MatchmakingBundle\Domain\DeclineReason;
use Phil\MatchmakingBundle\Domain\Event\PartnersIntroduced;
use Phil\MatchmakingBundle\Domain\Event\ResponseDeclined;
use Phil\MatchmakingBundle\Domain\Exception\InvalidQuery;
use Phil\MatchmakingBundle\Domain\Exception\ParticipationRefused;
use Phil\MatchmakingBundle\Domain\Exception\UnknownListing;
use Phil\MatchmakingBundle\Domain\Exception\UnknownResponse;
use Phil\MatchmakingBundle\Domain\Introduction;
use Phil\MatchmakingBundle\Domain\MatchmakingTerms;
use Phil\MatchmakingBundle\Domain\PartnerMatch;
use Phil\MatchmakingBundle\Domain\PartnerQuery;
use Phil\MatchmakingBundle\Domain\PlacePreference;
use Phil\MatchmakingBundle\Domain\ResponseRecord;
use Phil\MatchmakingBundle\Domain\ResponseTime;
use Phil\MatchmakingBundle\Domain\WidenedMatch;
use Phil\MatchmakingBundle\Domain\WideningSearch;
use Phil\MatchmakingBundle\Domain\WideningStep;
use Phil\MatchmakingBundle\Infrastructure\Memory\InMemoryPartnerListings;
use Phil\MatchmakingBundle\Infrastructure\Memory\InMemoryResponses;
use Phil\MatchmakingBundle\Tests\Unit\Fixture\LooseListings;
use Phil\MatchmakingBundle\Tests\Unit\Fixture\Members;
use Phil\MatchmakingBundle\Tests\Unit\Fixture\RecordingEvents;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(Matchmaking::class)]
#[CoversClass(SweepResult::class)]
#[CoversClass(ResponseDeclined::class)]
#[CoversClass(UnknownResponse::class)]
#[UsesClass(LazyAge::class)]
#[UsesClass(Introduction::class)]
#[UsesClass(PartnersIntroduced::class)]
#[UsesClass(MatchmakingTerms::class)]
#[UsesClass(ResponseRecord::class)]
#[UsesClass(ResponseTime::class)]
#[UsesClass(PartnerMatch::class)]
#[UsesClass(PartnerQuery::class)]
#[UsesClass(PlacePreference::class)]
#[UsesClass(WideningSearch::class)]
#[UsesClass(WideningStep::class)]
#[CoversClass(WidenedMatch::class)]
#[UsesClass(InMemoryPartnerListings::class)]
#[UsesClass(InMemoryResponses::class)]
final class MatchmakingResponsesTest extends TestCase
{
    private MockClock $clock;

    private KindPolicy $policy;

    private InMemoryPartnerListings $listings;

    private InMemoryResponses $responses;

    private Members $members;

    private RecordingEvents $events;

    /** @var list<string> */
    private array $optedIn = [];

    private Matchmaking $matchmaking;

    #[Override]
    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-12-09T12:00:00Z');
        $this->policy = KindPolicy::of(ListingKind::of('partners'), lifetimeDays: 30, reminderDays: 0);
        $this->listings = new InMemoryPartnerListings();
        $this->responses = new InMemoryResponses();
        $this->members = new Members();
        $this->events = new RecordingEvents();
        $this->matchmaking = $this->matchmaking($this->listings);
    }

    public function testASearchTakesApplicationsByDefaultWithADeadline(): void
    {
        $this->post('L-1', 'ann');

        $response = $this->respond('L-1', 'R-1', 'zoe');

        self::assertSame(ResponseStatus::Pending, $response->status);
        self::assertSame(AcceptanceMode::Application, $this->matchmaking->acceptanceOf(ListingId::of('L-1')));
        $record = $this->listings->record(ResponseId::of('R-1'));
        self::assertInstanceOf(ResponseRecord::class, $record);
        self::assertSame('ann', $record->author->value);
        self::assertEquals(new DateTimeImmutable('2026-12-16T12:00:01Z'), $record->answerBy);
        self::assertSame([], $this->events->dispatched);
    }

    public function testTheSiteSetsTheDeadlineAndTheDefaultMode(): void
    {
        $matchmaking = $this->matchmaking($this->listings, new MatchmakingTerms(AcceptanceMode::Application, 2));
        $matchmaking->draft(ListingId::of('L-1'), MemberId::of('ann'), Title::of('Players wanted'), Criteria::of(), Location::online());
        $matchmaking->submit(ListingId::of('L-1'));

        $matchmaking->respond(ListingId::of('L-1'), ResponseId::of('R-1'), MemberId::of('zoe'));

        self::assertEquals(new DateTimeImmutable('2026-12-11T12:00:00Z'), $this->listings->record(ResponseId::of('R-1'))?->answerBy);
        self::assertSame(AcceptanceMode::Instant, $this->matchmaking($this->listings, new MatchmakingTerms(AcceptanceMode::Instant))->acceptanceOf(ListingId::of('L-1')));
    }

    public function testAnInstantSearchIntroducesAtOnce(): void
    {
        $this->post('L-1', 'ann', AcceptanceMode::Instant);

        $response = $this->respond('L-1', 'R-1', 'zoe');

        self::assertSame(ResponseStatus::Accepted, $response->status);
        self::assertSame(ResponseStatus::Accepted, $this->responses->get(ResponseId::of('R-1'))?->status);
        $record = $this->listings->record(ResponseId::of('R-1'));
        self::assertSame(ResponseStatus::Accepted, $record?->status);
        self::assertNull($record->answerBy);
        self::assertEquals([new PartnersIntroduced('L-1', 'R-1', 'ann', 'zoe')], $this->events->dispatched);
    }

    public function testAnInstantSearchWhoseAuthorMayNoLongerTakePartLeavesNoResponse(): void
    {
        $this->post('L-1', 'ann', AcceptanceMode::Instant);
        $this->members->refused = ['ann'];

        try {
            $this->respond('L-1', 'R-1', 'zoe');
            self::fail('An author no longer allowed was introduced.');
        } catch (ParticipationRefused $participationRefused) {
            self::assertStringContainsString('"ann"', $participationRefused->getMessage());
        }

        self::assertNull($this->responses->get(ResponseId::of('R-1')));
        self::assertNull($this->listings->record(ResponseId::of('R-1')));
    }

    public function testAnAuthorChangesTheModeByEditingAndKeepsItWhenGivingNone(): void
    {
        $this->post('L-1', 'ann', AcceptanceMode::Instant);

        $this->matchmaking->edit(ListingId::of('L-1'), Title::of('Players wanted'), Criteria::of(), Location::online());
        self::assertSame(AcceptanceMode::Instant, $this->matchmaking->acceptanceOf(ListingId::of('L-1')));

        $this->matchmaking->edit(ListingId::of('L-1'), Title::of('Players wanted'), Criteria::of(), Location::online(), null, AcceptanceMode::Application);
        self::assertSame(AcceptanceMode::Application, $this->matchmaking->acceptanceOf(ListingId::of('L-1')));
    }

    public function testTheModeOfAnUnknownListingIsUnknown(): void
    {
        $this->expectException(UnknownListing::class);

        $this->matchmaking->acceptanceOf(ListingId::of('L-9'));
    }

    public function testAcceptingAnApplicationKeepsItsDecision(): void
    {
        $this->post('L-1', 'ann');
        $response = $this->respond('L-1', 'R-1', 'zoe');
        $this->clock->modify('+5 hours');

        $this->matchmaking->accept(ListingId::of('L-1'), $response);

        $record = $this->listings->record(ResponseId::of('R-1'));
        self::assertSame(ResponseStatus::Accepted, $record?->status);
        self::assertSame(5 * 3600, $record->decisionSeconds());
    }

    public function testADeclineReasonIsTheCandidatesAlone(): void
    {
        $this->post('L-1', 'ann');
        $response = $this->respond('L-1', 'R-1', 'zoe');

        $declined = $this->matchmaking->decline(ListingId::of('L-1'), $response, DeclineReason::Full);

        self::assertSame(ResponseStatus::Declined, $declined->status);
        self::assertSame(DeclineReason::Full, $this->matchmaking->declineReason(ResponseId::of('R-1'), MemberId::of('zoe')));
        self::assertNull($this->matchmaking->declineReason(ResponseId::of('R-1'), MemberId::of('ann')));
        self::assertNull($this->matchmaking->declineReason(ResponseId::of('R-1'), MemberId::of('bob')));
        self::assertEquals([new ResponseDeclined('L-1', 'R-1', 'zoe')], $this->events->dispatched);
    }

    public function testAnAuthorDeclinesWithoutAReasonButNeverWithTheSweeps(): void
    {
        $this->post('L-1', 'ann');
        $response = $this->respond('L-1', 'R-1', 'zoe');

        try {
            $this->matchmaking->decline(ListingId::of('L-1'), $response, DeclineReason::NoAnswer);
            self::fail('An author gave the reason of the sweep.');
        } catch (InvalidQuery $invalidQuery) {
            self::assertSame('An author declines with a reason of their own; "no answer" is the sweep\'s.', $invalidQuery->getMessage());
        }

        self::assertSame(ResponseStatus::Pending, $this->responses->get(ResponseId::of('R-1'))?->status);

        $this->matchmaking->decline(ListingId::of('L-1'), $response);

        self::assertNull($this->matchmaking->declineReason(ResponseId::of('R-1'), MemberId::of('zoe')));
        self::assertSame(ResponseStatus::Declined, $this->listings->record(ResponseId::of('R-1'))?->status);
    }

    public function testAResponseSentBeforeRecordsGetsOneWhenDecided(): void
    {
        $this->post('L-1', 'ann');
        $listing = $this->listings->get(ListingId::of('L-1'));
        self::assertNotNull($listing);
        $old = Response::pending(ResponseId::of('R-0'), $listing->id, MemberId::of('zoe'), $this->clock->now());
        $this->responses->save($old);

        $this->matchmaking->decline(ListingId::of('L-1'), $old, DeclineReason::Schedule);

        $record = $this->listings->record(ResponseId::of('R-0'));
        self::assertSame('ann', $record?->author->value);
        self::assertNull($record->answerBy);
        self::assertSame(DeclineReason::Schedule, $record->declineReason);
    }

    public function testWithdrawingKeepsTheRecordInStep(): void
    {
        $this->post('L-1', 'ann');
        $response = $this->respond('L-1', 'R-1', 'zoe');

        $this->matchmaking->withdraw($response);

        self::assertSame(ResponseStatus::Withdrawn, $this->listings->record(ResponseId::of('R-1'))?->status);
    }

    public function testAnUnknownResponseHasNoReasonNorAttendance(): void
    {
        foreach ([
            fn (): mixed => $this->matchmaking->declineReason(ResponseId::of('R-9'), MemberId::of('zoe')),
            fn (): mixed => $this->matchmaking->attendance(ResponseId::of('R-9'), MemberId::of('ann')),
            fn (): mixed => $this->matchmaking->noteAttendance(ResponseId::of('R-9'), Attendance::Came),
        ] as $step) {
            try {
                $step();
                self::fail('An unknown response was read.');
            } catch (UnknownResponse $unknownResponse) {
                self::assertSame('No response to a search for partners has the identifier "R-9".', $unknownResponse->getMessage());
            }
        }
    }

    public function testTheAttendanceOfAnIntroducedPartnerIsTheAuthorsAlone(): void
    {
        $this->post('L-1', 'ann', AcceptanceMode::Instant);
        $this->respond('L-1', 'R-1', 'zoe');

        $record = $this->matchmaking->noteAttendance(ResponseId::of('R-1'), Attendance::Absent);
        self::assertSame(Attendance::Absent, $record->attendance);
        $this->matchmaking->noteAttendance(ResponseId::of('R-1'), Attendance::Excused);

        self::assertSame(Attendance::Excused, $this->matchmaking->attendance(ResponseId::of('R-1'), MemberId::of('ann')));
        self::assertNull($this->matchmaking->attendance(ResponseId::of('R-1'), MemberId::of('zoe')));
        self::assertNull($this->matchmaking->attendance(ResponseId::of('R-1'), MemberId::of('bob')));
    }

    public function testOnlyAnIntroducedPartnerHasAnAttendance(): void
    {
        $this->post('L-1', 'ann');
        $this->respond('L-1', 'R-1', 'zoe');

        $this->expectException(ForbiddenTransition::class);

        $this->matchmaking->noteAttendance(ResponseId::of('R-1'), Attendance::Came);
    }

    public function testTheSweepLetsOverdueApplicationsLapse(): void
    {
        $this->post('L-1', 'ann');
        $this->respond('L-1', 'R-1', 'zoe');
        $this->clock->modify('+1 day');
        $this->respond('L-1', 'R-2', 'bob');
        $this->clock->modify('+6 days');

        self::assertEquals(new SweepResult(0, 0, 1), $this->matchmaking->sweep());

        self::assertSame(ResponseStatus::Declined, $this->responses->get(ResponseId::of('R-1'))?->status);
        self::assertSame(DeclineReason::NoAnswer, $this->matchmaking->declineReason(ResponseId::of('R-1'), MemberId::of('zoe')));
        self::assertSame(ResponseStatus::Pending, $this->responses->get(ResponseId::of('R-2'))?->status);
        self::assertEquals([new ResponseDeclined('L-1', 'R-1', 'zoe')], $this->events->dispatched);
        self::assertEquals(new SweepResult(0, 0, 0), $this->matchmaking->sweep());
    }

    public function testTheSweepLetsLapseNoMoreApplicationsThanItsLimit(): void
    {
        $this->post('L-1', 'ann');
        $this->respond('L-1', 'R-1', 'zoe');
        $this->respond('L-1', 'R-2', 'bob');
        $this->clock->modify('+7 days');

        self::assertSame(1, $this->matchmaking->sweep(1)->lapsed);
        self::assertSame(1, $this->matchmaking->sweep(1)->lapsed);
    }

    public function testTheSweepChecksAgainWhatTheStoreCallsOverdueAndLapsesTheRecordOfADeletedListing(): void
    {
        $loose = new LooseListings();
        $matchmaking = $this->matchmaking($loose);
        $matchmaking->draft(ListingId::of('L-1'), MemberId::of('ann'), Title::of('Players wanted'), Criteria::of(), Location::online());
        $matchmaking->submit(ListingId::of('L-1'));
        // Returned first by the store, though accepted: the sweep passes over it to the overdue one behind.
        $accepted = $matchmaking->respond(ListingId::of('L-1'), ResponseId::of('R-0'), MemberId::of('cid'));
        $matchmaking->accept(ListingId::of('L-1'), $accepted);
        $matchmaking->respond(ListingId::of('L-1'), ResponseId::of('R-1'), MemberId::of('zoe'));

        $this->clock->modify('+1 day');
        $matchmaking->respond(ListingId::of('L-1'), ResponseId::of('R-2'), MemberId::of('bob'));
        $this->clock->modify('+6 days');
        unset($loose->listings['L-1']);

        self::assertSame(1, $matchmaking->sweep()->lapsed);

        self::assertSame(ResponseStatus::Accepted, $loose->records['R-0']->status);
        self::assertSame(ResponseStatus::Declined, $loose->records['R-1']->status);
        self::assertSame(DeclineReason::NoAnswer, $loose->records['R-1']->declineReason);
        self::assertSame(ResponseStatus::Pending, $loose->records['R-2']->status);
        self::assertSame(ResponseStatus::Pending, $this->responses->get(ResponseId::of('R-1'))?->status, 'The deleted listing took its responses along.');
    }

    public function testNoResponseTimeUnlessTheSiteShowsIt(): void
    {
        $this->post('L-1', 'ann');
        $this->decideThree($this->matchmaking);

        self::assertNull($this->matchmaking->responseTimeOf(ListingId::of('L-1')));
    }

    public function testTheResponseTimeIsShownOnlyForAnAuthorWhoTurnedItOn(): void
    {
        $matchmaking = $this->withResponseTimes($this->listings);
        $matchmaking->draft(ListingId::of('L-1'), MemberId::of('ann'), Title::of('Players wanted'), Criteria::of(), Location::online());
        $matchmaking->submit(ListingId::of('L-1'));
        $this->decideThree($matchmaking);

        self::assertNull($matchmaking->responseTimeOf(ListingId::of('L-1')));

        $this->optedIn = ['ann'];
        $time = $this->withResponseTimes($this->listings)->responseTimeOf(ListingId::of('L-1'));

        self::assertInstanceOf(ResponseTime::class, $time);
        self::assertSame(2 * 3600, $time->medianSeconds);
        self::assertSame(3, $time->decisions);
    }

    public function testTheResponseTimeNeedsEnoughDecisionsAndAKnownListing(): void
    {
        $matchmaking = $this->withResponseTimes($this->listings);
        $this->optedIn = ['ann'];
        $matchmaking->draft(ListingId::of('L-1'), MemberId::of('ann'), Title::of('Players wanted'), Criteria::of(), Location::online());
        $matchmaking->submit(ListingId::of('L-1'));

        $response = $matchmaking->respond(ListingId::of('L-1'), ResponseId::of('R-1'), MemberId::of('zoe'));
        $matchmaking->accept(ListingId::of('L-1'), $response);

        self::assertNull($matchmaking->responseTimeOf(ListingId::of('L-1')));

        $this->expectException(UnknownListing::class);

        $matchmaking->responseTimeOf(ListingId::of('L-9'));
    }

    public function testTheResponseTimeChecksAgainWhatTheStoreReturnsAndReadsASample(): void
    {
        $loose = new LooseListings();
        $matchmaking = $this->withResponseTimes($loose);
        $this->optedIn = ['ann'];

        foreach (['L-1' => 'ann', 'L-2' => 'bob'] as $id => $author) {
            $matchmaking->draft(ListingId::of($id), MemberId::of($author), Title::of('Players wanted'), Criteria::of(), Location::online());
            $matchmaking->submit(ListingId::of($id));
        }

        // Another author's decisions, and an undecided application, that the store wrongly returns.
        $bobs = $matchmaking->respond(ListingId::of('L-2'), ResponseId::of('B-1'), MemberId::of('zoe'));
        $this->clock->modify('+90 hours');
        $matchmaking->accept(ListingId::of('L-2'), $bobs);
        $matchmaking->respond(ListingId::of('L-1'), ResponseId::of('P-1'), MemberId::of('zoe'));

        for ($i = 0; $i < ResponseTime::SAMPLE + 1; ++$i) {
            $response = $matchmaking->respond(ListingId::of('L-1'), ResponseId::of('R-'.$i), MemberId::of('m'.$i));
            $this->clock->modify(\sprintf('+%d hours', $i < ResponseTime::SAMPLE ? 1 : 50));
            $matchmaking->accept(ListingId::of('L-1'), $response);
        }

        $time = $matchmaking->responseTimeOf(ListingId::of('L-1'));

        self::assertSame(ResponseTime::SAMPLE, $time?->decisions);
        self::assertSame(3600, $time->medianSeconds);
    }

    public function testAWideningSearchAddsTheWiderStepsOnceTheirWaitHasPassed(): void
    {
        $this->post('L-1', 'ann', null, Location::area('Laval'));
        $this->post('L-2', 'bob', null, Location::area('Montréal'));
        $this->post('L-3', 'cid');
        $search = new WideningSearch(
            $this->clock->now(),
            10,
            new WideningStep(new PartnerQuery(Criteria::of(), PlacePreference::near('Laval'))),
            new WideningStep(new PartnerQuery(Criteria::of(), PlacePreference::near('Montréal')), 30),
            new WideningStep(new PartnerQuery(Criteria::of(), PlacePreference::nearOrOnline('Laval')), 60),
        );

        self::assertSame([[0, 'L-1']], $this->found($search));

        $this->clock->modify('+30 minutes');
        self::assertSame([[0, 'L-1'], [1, 'L-2']], $this->found($search));

        $this->clock->modify('+30 minutes');
        self::assertSame([[0, 'L-1'], [1, 'L-2'], [2, 'L-3']], $this->found($search), 'A listing a narrower step found is listed once.');
    }

    public function testAWideningSearchStopsAtItsLimit(): void
    {
        $this->post('L-1', 'ann', null, Location::area('Laval'));
        $this->post('L-2', 'bob');
        $this->post('L-3', 'cid');
        $search = new WideningSearch(
            $this->clock->now(),
            2,
            new WideningStep(new PartnerQuery(Criteria::of(), PlacePreference::near('Laval'))),
            new WideningStep(new PartnerQuery(Criteria::of(), PlacePreference::online())),
        );

        self::assertSame([[0, 'L-1'], [1, 'L-3']], $this->found($search));
    }

    public function testAWideningSearchHonoursEachStepsCriteriaAndAsksTheAgeOnce(): void
    {
        $this->post('L-1', 'ann', null, null, [Criterion::flag('beginners', true)], 16);
        $this->post('L-2', 'bob', null, null, [], 16);
        $this->members->ages = ['zoe' => 17];
        $search = new WideningSearch(
            $this->clock->now(),
            10,
            new WideningStep(new PartnerQuery(Criteria::of([Criterion::flag('beginners', true)]), PlacePreference::online())),
            new WideningStep(new PartnerQuery(Criteria::of(), PlacePreference::online())),
        );

        self::assertSame([[0, 'L-1'], [1, 'L-2']], $this->found($search));
        self::assertSame(1, $this->members->ageQuestions);
    }

    public function testAWideningSearcherRefusedFindsNothing(): void
    {
        $this->members->refused = ['zoe'];

        $this->expectException(ParticipationRefused::class);

        $this->matchmaking->searchWidening(MemberId::of('zoe'), new WideningSearch($this->clock->now(), 1, new WideningStep(new PartnerQuery(Criteria::of(), PlacePreference::online()))));
    }

    private function matchmaking(PartnerListings $listings, MatchmakingTerms $terms = new MatchmakingTerms(), ?ResponseTimeOptIns $optIns = null): Matchmaking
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
            $terms,
            $optIns,
        );
    }

    private function withResponseTimes(PartnerListings $listings): Matchmaking
    {
        $optedIn = &$this->optedIn;

        return $this->matchmaking($listings, new MatchmakingTerms(), new class($optedIn) implements ResponseTimeOptIns {
            /**
             * @param list<string> $optedIn
             */
            public function __construct(private array &$optedIn)
            {
            }

            #[Override]
            public function showsResponseTime(MemberId $member): bool
            {
                return \in_array($member->value, $this->optedIn, true);
            }
        });
    }

    /**
     * Three applications to L-1, decided after 1, 2 and 4 hours: a median of 2 hours.
     */
    private function decideThree(Matchmaking $matchmaking): void
    {
        foreach (['zoe' => 1, 'bob' => 2, 'cid' => 4] as $respondent => $hours) {
            $response = $matchmaking->respond(ListingId::of('L-1'), ResponseId::of('R-'.$respondent), MemberId::of($respondent));
            $this->clock->modify(\sprintf('+%d hours', $hours));
            $matchmaking->decline(ListingId::of('L-1'), $response);
        }
    }

    /**
     * @param list<Criterion> $criteria
     */
    private function post(string $id, string $author, ?AcceptanceMode $acceptance = null, ?Location $location = null, array $criteria = [], ?int $minimumAge = null): void
    {
        $this->matchmaking->draft(ListingId::of($id), MemberId::of($author), Title::of('Players wanted'), Criteria::of($criteria), $location ?? Location::online(), $minimumAge, $acceptance);
        $this->matchmaking->submit(ListingId::of($id));

        $this->clock->modify('+1 second');
    }

    private function respond(string $listing, string $response, string $respondent): Response
    {
        return $this->matchmaking->respond(ListingId::of($listing), ResponseId::of($response), MemberId::of($respondent));
    }

    /**
     * @return list<array{int, string}>
     */
    private function found(WideningSearch $search): array
    {
        return array_map(
            static fn (WidenedMatch $match): array => [$match->step, $match->match->listing->value],
            $this->matchmaking->searchWidening(MemberId::of('zoe'), $search),
        );
    }
}
