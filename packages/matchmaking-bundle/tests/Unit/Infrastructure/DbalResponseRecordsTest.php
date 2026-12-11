<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Override;
use Phil\Listings\ListingId;
use Phil\Listings\MemberId;
use Phil\Listings\Response;
use Phil\Listings\ResponseId;
use Phil\Listings\ResponseStatus;
use Phil\MatchmakingBundle\Domain\Attendance;
use Phil\MatchmakingBundle\Domain\DeclineReason;
use Phil\MatchmakingBundle\Domain\Exception\StoredRowUnreadable;
use Phil\MatchmakingBundle\Domain\ResponseRecord;
use Phil\MatchmakingBundle\Infrastructure\Doctrine\DbalResponseRecords;
use Phil\MatchmakingBundle\Infrastructure\Doctrine\MatchmakingTables;
use Phil\MatchmakingBundle\Infrastructure\Doctrine\StoredRows;
use Phil\MatchmakingBundle\Tests\Unit\Fixture\InsertCountingConnection;
use Phil\MatchmakingBundle\Tests\Unit\Fixture\MatchmakingDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DbalResponseRecords::class)]
#[UsesClass(MatchmakingTables::class)]
#[UsesClass(StoredRows::class)]
#[UsesClass(StoredRowUnreadable::class)]
#[UsesClass(ResponseRecord::class)]
final class DbalResponseRecordsTest extends TestCase
{
    private const string PREFIX = 'app_partners_';

    private const string TABLE = 'app_partners_response_record';

    private DateTimeImmutable $at;

    private InsertCountingConnection $connection;

    private DbalResponseRecords $store;

    #[Override]
    protected function setUp(): void
    {
        $this->at = new DateTimeImmutable('2026-12-09T12:00:00Z');
        $this->connection = MatchmakingDatabase::connect(self::PREFIX);
        $this->store = new DbalResponseRecords($this->connection, self::PREFIX);
    }

    public function testARecordComesBackWhole(): void
    {
        $record = $this->record('R-1', 'ann', '+7 days')
            ->following($this->response('R-1')->accept($this->at->modify('+2 days')))
            ->attended(Attendance::Excused);
        $this->store->saveRecord($record);
        $read = $this->store->record(ResponseId::of('R-1'));

        self::assertNotNull($read);
        self::assertSame('R-1', $read->response->value);
        self::assertSame('L-1', $read->listing->value);
        self::assertSame('ann', $read->author->value);
        self::assertSame('bob', $read->respondent->value);
        self::assertSame(ResponseStatus::Accepted, $read->status);
        self::assertEquals($this->at, $read->sentAt);
        self::assertEquals($this->at->modify('+7 days'), $read->answerBy);
        self::assertEquals($this->at->modify('+2 days'), $read->decidedAt);
        self::assertNull($read->declineReason);
        self::assertSame(Attendance::Excused, $read->attendance);
        self::assertNull($this->store->record(ResponseId::of('R-2')));
    }

    public function testARecordWithoutDeadlineAndDeclinedComesBackWhole(): void
    {
        $this->store->saveRecord(ResponseRecord::of($this->response('R-1'), MemberId::of('ann'), null)->following($this->response('R-1')->decline($this->at), DeclineReason::Schedule));
        $read = $this->store->record(ResponseId::of('R-1'));

        self::assertNotNull($read);
        self::assertNull($read->answerBy);
        self::assertSame(DeclineReason::Schedule, $read->declineReason);
        self::assertNull($read->attendance);
    }

    public function testASaveReplacesTheRecord(): void
    {
        $this->store->saveRecord($this->record('R-1', 'ann', '+7 days'));
        $this->store->saveRecord($this->record('R-1', 'ann', '+7 days')->following($this->response('R-1')->decline($this->at)));

        self::assertSame(1, $this->connection->inserts);
        self::assertSame(ResponseStatus::Declined, $this->store->record(ResponseId::of('R-1'))?->status);
    }

    public function testOverdueApplicationsArePendingPastTheirDeadlineSoonestFirst(): void
    {
        $this->store->saveRecord($this->record('R-1', 'ann', '+2 days'));
        $this->store->saveRecord($this->record('R-2', 'ann', '+1 day'));
        $this->store->saveRecord($this->record('R-0', 'ann', '+1 day'));
        $this->store->saveRecord($this->record('R-3', 'ann', '+5 days'));
        $this->store->saveRecord($this->record('R-4', 'ann', '+1 day')->following($this->response('R-4')->accept($this->at)));
        $this->store->saveRecord(ResponseRecord::of($this->response('R-5'), MemberId::of('ann'), null));

        $at = $this->at->modify('+2 days');

        self::assertSame(['R-0', 'R-2', 'R-1'], $this->ids($this->store->overdue($at, 10)));
        self::assertSame(['R-0'], $this->ids($this->store->overdue($at, 1)));
        self::assertSame(['R-0', 'R-2'], $this->ids($this->store->overdue($at->modify('-1 second'), 10)));
    }

    public function testTheDecisionsOfAnAuthorComeLatestFirst(): void
    {
        $this->store->saveRecord($this->record('R-1', 'ann', '+7 days')->following($this->response('R-1')->accept($this->at->modify('+1 hour'))));
        $this->store->saveRecord($this->record('R-2', 'ann', '+7 days')->following($this->response('R-2')->decline($this->at->modify('+3 hours'))));
        $this->store->saveRecord($this->record('R-0', 'ann', '+7 days')->following($this->response('R-0')->decline($this->at->modify('+3 hours'))));
        $this->store->saveRecord($this->record('R-3', 'ann', '+7 days')->following($this->response('R-3')->withdraw($this->at->modify('+5 hours'))));
        $this->store->saveRecord($this->record('R-4', 'ann', '+7 days'));
        $this->store->saveRecord($this->record('R-5', 'cat', '+7 days')->following($this->response('R-5')->accept($this->at)));
        $this->store->saveRecord(ResponseRecord::of($this->response('R-6'), MemberId::of('ann'), null)->following($this->response('R-6')->accept($this->at->modify('+9 hours'))));

        self::assertSame(['R-0', 'R-2', 'R-1'], $this->ids($this->store->decisionsFor(MemberId::of('ann'), 10)));
        self::assertSame(['R-0', 'R-2'], $this->ids($this->store->decisionsFor(MemberId::of('ann'), 2)));
    }

    public function testTheDefaultPrefix(): void
    {
        $store = new DbalResponseRecords(MatchmakingDatabase::connect());
        $store->saveRecord($this->record('R-1', 'ann', '+1 day'));

        self::assertNotNull($store->record(ResponseId::of('R-1')));
    }

    #[TestWith(['status', 'lost'])]
    #[TestWith(['decline_reason', 'bored'])]
    #[TestWith(['attendance', 'late'])]
    #[TestWith(['sent_at', 'soon'])]
    public function testARecordTheBundleDidNotWriteIsRefused(string $column, string $value): void
    {
        $this->store->saveRecord($this->record('R-1', 'ann', '+1 day'));
        $this->connection->update(self::TABLE, [$column => $value], ['id' => 'R-1']);

        $this->expectExceptionObject(StoredRowUnreadable::column(self::TABLE, $column));

        $this->store->record(ResponseId::of('R-1'));
    }

    public function testARecordPhilListingsRefusesIsRefused(): void
    {
        $this->store->saveRecord($this->record('R-1', 'ann', '+1 day'));
        $this->connection->update(self::TABLE, ['author' => '-ann'], ['id' => 'R-1']);

        $this->expectExceptionObject(new StoredRowUnreadable('A row of "app_partners_response_record" holds values matchmaking does not write.'));

        $this->store->record(ResponseId::of('R-1'));
    }

    private function response(string $id): Response
    {
        return Response::pending(ResponseId::of($id), ListingId::of('L-1'), MemberId::of('bob'), $this->at);
    }

    private function record(string $id, string $author, string $deadline): ResponseRecord
    {
        return ResponseRecord::of($this->response($id), MemberId::of($author), $this->at->modify($deadline));
    }

    /**
     * @param iterable<ResponseRecord> $records
     *
     * @return list<string>
     */
    private function ids(iterable $records): array
    {
        $ids = [];

        foreach ($records as $record) {
            $ids[] = $record->response->value;
        }

        return $ids;
    }
}
