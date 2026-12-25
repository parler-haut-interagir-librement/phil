<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Tests\Unit\Application;

use Override;
use Phil\Listings\Criteria;
use Phil\Listings\Exception\ResponseRefused;
use Phil\Listings\KindPolicies;
use Phil\Listings\KindPolicy;
use Phil\Listings\ListingId;
use Phil\Listings\ListingKind;
use Phil\Listings\ListingStatus;
use Phil\Listings\Location;
use Phil\Listings\MemberId;
use Phil\Listings\Refusal;
use Phil\Listings\Responder;
use Phil\Listings\ResponseId;
use Phil\Listings\ResponseStatus;
use Phil\Listings\Title;
use Phil\MatchmakingBundle\Application\ContactCards;
use Phil\MatchmakingBundle\Application\ContactCodeSigner;
use Phil\MatchmakingBundle\Application\LazyAge;
use Phil\MatchmakingBundle\Application\Matchmaking;
use Phil\MatchmakingBundle\Application\SweepResult;
use Phil\MatchmakingBundle\Domain\AcceptanceMode;
use Phil\MatchmakingBundle\Domain\Attendance;
use Phil\MatchmakingBundle\Domain\ContactCode;
use Phil\MatchmakingBundle\Domain\ContactExchange;
use Phil\MatchmakingBundle\Domain\Contract\PartnerListings;
use Phil\MatchmakingBundle\Domain\DeclineReason;
use Phil\MatchmakingBundle\Domain\Event\ContactsExchanged;
use Phil\MatchmakingBundle\Domain\Event\PartnersIntroduced;
use Phil\MatchmakingBundle\Domain\Event\ResponseDeclined;
use Phil\MatchmakingBundle\Domain\Exception\InvalidQuery;
use Phil\MatchmakingBundle\Domain\ExchangeId;
use Phil\MatchmakingBundle\Domain\Introduction;
use Phil\MatchmakingBundle\Domain\MatchmakingTerms;
use Phil\MatchmakingBundle\Domain\PartnerMatch;
use Phil\MatchmakingBundle\Domain\PartnerQuery;
use Phil\MatchmakingBundle\Domain\PlacePreference;
use Phil\MatchmakingBundle\Domain\ResponseRecord;
use Phil\MatchmakingBundle\Infrastructure\Doctrine\DbalContactExchanges;
use Phil\MatchmakingBundle\Infrastructure\Doctrine\DbalPartnerListings;
use Phil\MatchmakingBundle\Infrastructure\Doctrine\DbalResponseRecords;
use Phil\MatchmakingBundle\Infrastructure\Doctrine\DbalResponses;
use Phil\MatchmakingBundle\Infrastructure\Doctrine\MatchmakingTables;
use Phil\MatchmakingBundle\Infrastructure\Doctrine\StoredRows;
use Phil\MatchmakingBundle\Tests\Unit\Fixture\InsertCountingConnection;
use Phil\MatchmakingBundle\Tests\Unit\Fixture\MatchmakingDatabase;
use Phil\MatchmakingBundle\Tests\Unit\Fixture\Members;
use Phil\MatchmakingBundle\Tests\Unit\Fixture\RecordingEvents;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * The service on the "doctrine" store, end to end: each step reads back what the step before saved.
 */
#[CoversClass(Matchmaking::class)]
#[UsesClass(ContactCards::class)]
#[UsesClass(ContactCodeSigner::class)]
#[UsesClass(ContactCode::class)]
#[UsesClass(ContactExchange::class)]
#[UsesClass(ContactsExchanged::class)]
#[UsesClass(ExchangeId::class)]
#[UsesClass(LazyAge::class)]
#[UsesClass(SweepResult::class)]
#[UsesClass(Introduction::class)]
#[UsesClass(PartnersIntroduced::class)]
#[UsesClass(ResponseDeclined::class)]
#[UsesClass(MatchmakingTerms::class)]
#[UsesClass(PartnerMatch::class)]
#[UsesClass(PartnerQuery::class)]
#[UsesClass(PlacePreference::class)]
#[UsesClass(ResponseRecord::class)]
#[UsesClass(DbalContactExchanges::class)]
#[UsesClass(DbalPartnerListings::class)]
#[UsesClass(DbalResponseRecords::class)]
#[UsesClass(DbalResponses::class)]
#[UsesClass(MatchmakingTables::class)]
#[UsesClass(StoredRows::class)]
final class MatchmakingOnDoctrineTest extends TestCase
{
    private MockClock $clock;

    private KindPolicy $policy;

    private InsertCountingConnection $connection;

    private DbalResponses $responses;

    private DbalResponseRecords $records;

    private Members $members;

    private RecordingEvents $events;

    private Matchmaking $matchmaking;

    #[Override]
    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-12-09T12:00:00Z');
        $this->policy = KindPolicy::of(ListingKind::of('partners'), lifetimeDays: 30, reminderDays: 0);
        $this->connection = MatchmakingDatabase::connect();
        $this->responses = new DbalResponses($this->connection);
        $this->records = new DbalResponseRecords($this->connection);
        $this->members = new Members();
        $this->events = new RecordingEvents();
        $this->matchmaking = new Matchmaking(
            new DbalPartnerListings($this->connection),
            $this->policy,
            new Responder(new KindPolicies([$this->policy]), $this->members, $this->members, $this->responses, $this->clock),
            $this->members,
            $this->members,
            $this->members,
            $this->events,
            $this->clock,
            new MatchmakingTerms(),
            null,
            $this->records,
        );
    }

    public function testAnApplicationIsSearchedAnsweredAcceptedAndAttended(): void
    {
        $this->matchmaking->draft(ListingId::of('L-1'), MemberId::of('ann'), Title::of('Players wanted'), Criteria::of(), Location::area('Montréal', '1 rue X'), null, AcceptanceMode::Application);
        $this->matchmaking->submit(ListingId::of('L-1'));

        $this->clock->modify('+1 hour');

        $found = $this->matchmaking->search(MemberId::of('zoe'), new PartnerQuery(Criteria::of(), PlacePreference::near('MONTRÉAL')));
        self::assertSame(['L-1'], array_map(static fn (PartnerMatch $match): string => $match->listing->value, $found));
        self::assertSame('Montréal', $found[0]->location->area);

        $sent = $this->matchmaking->respond(ListingId::of('L-1'), ResponseId::of('R-1'), MemberId::of('zoe'));
        self::assertSame(ResponseStatus::Pending, $sent->status);
        self::assertSame(1, $this->responses->countOpen(ListingId::of('L-1')));
        self::assertSame('2026-12-16 13:00:00', $this->records->record(ResponseId::of('R-1'))?->answerBy?->format('Y-m-d H:i:s'));

        $introduction = $this->matchmaking->accept(ListingId::of('L-1'), $sent);
        self::assertSame('zoe', $introduction->partner->value);
        self::assertSame(ResponseStatus::Accepted, $this->responses->get(ResponseId::of('R-1'))?->status);

        $this->matchmaking->noteAttendance(ResponseId::of('R-1'), Attendance::Came);
        self::assertSame(Attendance::Came, $this->matchmaking->attendance(ResponseId::of('R-1'), MemberId::of('ann')));
        self::assertNull($this->matchmaking->attendance(ResponseId::of('R-1'), MemberId::of('zoe')));
        self::assertCount(1, $this->events->dispatched);
    }

    #[TestWith([AcceptanceMode::Application, ResponseStatus::Pending])]
    #[TestWith([AcceptanceMode::Instant, ResponseStatus::Accepted])]
    public function testAnIdentifierAnotherMemberTookLeavesTheirResponseAndRecord(AcceptanceMode $mode, ResponseStatus $status): void
    {
        $this->matchmaking->draft(ListingId::of('L-1'), MemberId::of('ann'), Title::of('Players wanted'), Criteria::of(), Location::online(), null, $mode);
        $this->matchmaking->submit(ListingId::of('L-1'));
        $this->matchmaking->respond(ListingId::of('L-1'), ResponseId::of('R-1'), MemberId::of('zoe'));

        $events = $this->events->dispatched;

        try {
            $this->matchmaking->respond(ListingId::of('L-1'), ResponseId::of('R-1'), MemberId::of('bob'));
            self::fail('A response took the identifier of another.');
        } catch (ResponseRefused $responseRefused) {
            self::assertSame(Refusal::IdentifierTaken, $responseRefused->refusal);
        }

        self::assertSame('zoe', $this->responses->get(ResponseId::of('R-1'))?->respondent->value);
        self::assertSame($status, $this->responses->get(ResponseId::of('R-1'))->status);
        self::assertSame('zoe', $this->records->record(ResponseId::of('R-1'))?->respondent->value);
        self::assertSame($events, $this->events->dispatched);
    }

    public function testAnApplicationLeftUnansweredLapsesAtTheSweep(): void
    {
        $this->matchmaking->draft(ListingId::of('L-1'), MemberId::of('ann'), Title::of('Players wanted'), Criteria::of(), Location::online());
        $this->matchmaking->submit(ListingId::of('L-1'));
        $this->matchmaking->respond(ListingId::of('L-1'), ResponseId::of('R-1'), MemberId::of('zoe'));

        $this->clock->modify('+7 days');

        self::assertSame(1, $this->matchmaking->sweep()->lapsed);
        self::assertSame(DeclineReason::NoAnswer, $this->matchmaking->declineReason(ResponseId::of('R-1'), MemberId::of('zoe')));
        self::assertSame(0, $this->responses->countOpen(ListingId::of('L-1')));
        self::assertSame(0, $this->matchmaking->sweep()->lapsed);

        $this->clock->modify('+30 days');

        self::assertSame(1, $this->matchmaking->sweep()->expired);
        self::assertSame(ListingStatus::Expired, new DbalPartnerListings($this->connection)->get(ListingId::of('L-1'))?->status);
    }

    public function testContactsAreExchangedByAScannedAddress(): void
    {
        $cards = new ContactCards(new DbalContactExchanges($this->connection), $this->members, $this->members, $this->events, $this->clock, new ContactCodeSigner('the secret of the site, long enough', 'https://example.com/contact', $this->clock));

        $exchange = $cards->exchange($cards->offer(MemberId::of('ann')), ExchangeId::of('X-1'), MemberId::of('bob'));
        $cards->annotate($exchange->id, MemberId::of('bob'), 'Met at the café');

        self::assertTrue($cards->mayShowContact(MemberId::of('ann'), MemberId::of('bob')));
        self::assertSame('Met at the café', $cards->exchangesOf(MemberId::of('bob'))[0]->noteOf(MemberId::of('bob')));
        self::assertSame('X-1', $cards->exchange($cards->offer(MemberId::of('bob')), ExchangeId::of('X-2'), MemberId::of('ann'))->id->value);
    }

    public function testAStoreOfListingsAloneNeedsAStoreOfRecords(): void
    {
        $this->expectExceptionObject(InvalidQuery::because('Matchmaking needs a store of ResponseRecords.'));

        new Matchmaking(
            self::createStub(PartnerListings::class),
            $this->policy,
            new Responder(new KindPolicies([$this->policy]), $this->members, $this->members, $this->responses, $this->clock),
            $this->members,
            $this->members,
            $this->members,
            $this->events,
            $this->clock,
        );
    }
}
