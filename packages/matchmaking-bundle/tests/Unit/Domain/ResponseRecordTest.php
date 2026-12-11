<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\Listings\Exception\ForbiddenTransition;
use Phil\Listings\ListingId;
use Phil\Listings\MemberId;
use Phil\Listings\Response;
use Phil\Listings\ResponseId;
use Phil\Listings\ResponseStatus;
use Phil\MatchmakingBundle\Domain\Attendance;
use Phil\MatchmakingBundle\Domain\DeclineReason;
use Phil\MatchmakingBundle\Domain\ResponseRecord;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ResponseRecord::class)]
final class ResponseRecordTest extends TestCase
{
    private DateTimeImmutable $sentAt;

    protected function setUp(): void
    {
        $this->sentAt = new DateTimeImmutable('2026-12-09T12:00:00Z');
    }

    public function testARecordFollowsItsResponse(): void
    {
        $record = $this->application();

        self::assertSame('R-1', $record->response->value);
        self::assertSame('L-1', $record->listing->value);
        self::assertSame('ann', $record->author->value);
        self::assertSame('zoe', $record->respondent->value);
        self::assertSame(ResponseStatus::Pending, $record->status);
        self::assertSame($this->sentAt, $record->sentAt);
        self::assertNull($record->decidedAt);
        self::assertNull($record->declineReason);
        self::assertNull($record->attendance);

        $declinedAt = $this->sentAt->modify('+3 hours');
        $declined = $record->following($record->toResponse()->decline($declinedAt), DeclineReason::Full);

        self::assertSame(ResponseStatus::Declined, $declined->status);
        self::assertSame($declinedAt, $declined->decidedAt);
        self::assertSame(DeclineReason::Full, $declined->declineReason);
        self::assertEquals($record->answerBy, $declined->answerBy);
        self::assertSame(10_800, $declined->decisionSeconds());
    }

    public function testTheResponseIsRebuiltFromTheRecord(): void
    {
        $accepted = $this->application()->toResponse()->accept($this->sentAt->modify('+1 hour'));
        $record = $this->application()->following($accepted);

        self::assertEquals($accepted, $record->toResponse());
    }

    public function testARestoredRecordKeepsEverything(): void
    {
        $answerBy = $this->sentAt->modify('+7 days');
        $decidedAt = $this->sentAt->modify('+1 day');
        $record = ResponseRecord::restore(ResponseId::of('R-1'), ListingId::of('L-1'), MemberId::of('ann'), MemberId::of('zoe'), ResponseStatus::Accepted, $this->sentAt, $answerBy, $decidedAt, null, Attendance::Came);

        self::assertSame($answerBy, $record->answerBy);
        self::assertSame($decidedAt, $record->decidedAt);
        self::assertSame(Attendance::Came, $record->attendance);
        self::assertSame(DeclineReason::Other, ResponseRecord::restore(ResponseId::of('R-1'), ListingId::of('L-1'), MemberId::of('ann'), MemberId::of('zoe'), ResponseStatus::Declined, $this->sentAt, null, null, DeclineReason::Other, null)->declineReason);
    }

    public function testOnlyAnIntroducedPartnerHasAnAttendanceWhichAFollowingKeeps(): void
    {
        try {
            $this->application()->attended(Attendance::Came);
            self::fail('A pending response got an attendance.');
        } catch (ForbiddenTransition $forbiddenTransition) {
            self::assertSame('Only an introduced partner has an attendance; this response is pending.', $forbiddenTransition->getMessage());
        }

        $accepted = $this->application()->following($this->application()->toResponse()->accept($this->sentAt));
        $attended = $accepted->attended(Attendance::Absent);

        self::assertSame(Attendance::Absent, $attended->attendance);
        self::assertSame(ResponseStatus::Accepted, $attended->status);
        self::assertSame(Attendance::Absent, $attended->following($attended->toResponse()->withdraw($this->sentAt))->attendance);
        self::assertEquals($accepted->decidedAt, $attended->decidedAt);
    }

    public function testAnApplicationIsOverdueFromItsDeadlineWhilePending(): void
    {
        $record = $this->application();
        $deadline = $this->sentAt->modify('+7 days');

        self::assertFalse($record->isOverdueAt($deadline->modify('-1 second')));
        self::assertTrue($record->isOverdueAt($deadline));
        self::assertFalse($record->following($record->toResponse()->accept($this->sentAt))->isOverdueAt($deadline));
        self::assertFalse($this->instant()->isOverdueAt($deadline));
    }

    public function testOnlyADecidedApplicationHasADecisionTime(): void
    {
        $record = $this->application();
        $at = $this->sentAt->modify('+2 hours');

        self::assertNull($record->decisionSeconds());
        self::assertSame(7200, $record->following($record->toResponse()->accept($at))->decisionSeconds());
        self::assertNull($record->following($record->toResponse()->withdraw($at))->decisionSeconds());
        self::assertNull($this->instant()->following($this->instant()->toResponse()->accept($at))->decisionSeconds());
    }

    public function testALapsedApplicationCountsUntilItsDeadline(): void
    {
        $record = $this->application();
        $lapsed = $record->following($record->toResponse()->decline($this->sentAt->modify('+9 days')), DeclineReason::NoAnswer);

        self::assertSame(7 * 86_400, $lapsed->decisionSeconds());
    }

    private function application(): ResponseRecord
    {
        return ResponseRecord::of(Response::pending(ResponseId::of('R-1'), ListingId::of('L-1'), MemberId::of('zoe'), $this->sentAt), MemberId::of('ann'), $this->sentAt->modify('+7 days'));
    }

    private function instant(): ResponseRecord
    {
        return ResponseRecord::of(Response::pending(ResponseId::of('R-1'), ListingId::of('L-1'), MemberId::of('zoe'), $this->sentAt), MemberId::of('ann'), null);
    }
}
