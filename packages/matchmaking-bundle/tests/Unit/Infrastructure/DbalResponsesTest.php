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
use Phil\MatchmakingBundle\Domain\Exception\StoredRowUnreadable;
use Phil\MatchmakingBundle\Infrastructure\Doctrine\DbalResponses;
use Phil\MatchmakingBundle\Infrastructure\Doctrine\MatchmakingTables;
use Phil\MatchmakingBundle\Infrastructure\Doctrine\StoredRows;
use Phil\MatchmakingBundle\Tests\Unit\Fixture\InsertCountingConnection;
use Phil\MatchmakingBundle\Tests\Unit\Fixture\MatchmakingDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DbalResponses::class)]
#[UsesClass(MatchmakingTables::class)]
#[UsesClass(StoredRows::class)]
#[UsesClass(StoredRowUnreadable::class)]
final class DbalResponsesTest extends TestCase
{
    private const string PREFIX = 'app_partners_';

    private DateTimeImmutable $at;

    private InsertCountingConnection $connection;

    private DbalResponses $store;

    #[Override]
    protected function setUp(): void
    {
        $this->at = new DateTimeImmutable('2026-12-09T12:00:00Z');
        $this->connection = MatchmakingDatabase::connect(self::PREFIX);
        $this->store = new DbalResponses($this->connection, self::PREFIX);
    }

    public function testAResponseComesBackWhole(): void
    {
        $this->store->save($this->pending('R-1', 'L-1', 'bob')->accept($this->at->modify('+1 hour')));
        $read = $this->store->get(ResponseId::of('R-1'));

        self::assertNotNull($read);
        self::assertSame('R-1', $read->id->value);
        self::assertSame('L-1', $read->listing->value);
        self::assertSame('bob', $read->respondent->value);
        self::assertSame(ResponseStatus::Accepted, $read->status);
        self::assertEquals($this->at, $read->sentAt);
        self::assertEquals($this->at->modify('+1 hour'), $read->decidedAt);
        self::assertNull($this->store->get(ResponseId::of('R-2')));
        $this->store->save($this->pending('R-2', 'L-1', 'cat'));
        self::assertNull($this->store->get(ResponseId::of('R-2'))?->decidedAt);
    }

    public function testOpenResponsesArePendingOrAcceptedOnTheListing(): void
    {
        $this->store->save($this->pending('R-1', 'L-1', 'bob'));
        $this->store->save($this->pending('R-2', 'L-1', 'cat')->accept($this->at));
        $this->store->save($this->pending('R-3', 'L-1', 'dan')->decline($this->at));
        $this->store->save($this->pending('R-4', 'L-1', 'eve')->withdraw($this->at));
        $this->store->save($this->pending('R-5', 'L-2', 'bob'));

        self::assertSame(2, $this->store->countOpen(ListingId::of('L-1')));
        self::assertSame(1, $this->store->countOpen(ListingId::of('L-2')));
        self::assertSame(0, $this->store->countOpen(ListingId::of('L-3')));
        self::assertTrue($this->store->hasOpen(ListingId::of('L-1'), MemberId::of('bob')));
        self::assertTrue($this->store->hasOpen(ListingId::of('L-1'), MemberId::of('cat')));
        self::assertFalse($this->store->hasOpen(ListingId::of('L-1'), MemberId::of('dan')));
        self::assertFalse($this->store->hasOpen(ListingId::of('L-1'), MemberId::of('eve')));
        self::assertFalse($this->store->hasOpen(ListingId::of('L-2'), MemberId::of('cat')));
    }

    public function testASaveReplacesTheResponse(): void
    {
        $this->store->save($this->pending('R-1', 'L-1', 'bob'));
        $this->store->save($this->pending('R-1', 'L-1', 'bob')->decline($this->at));

        self::assertSame(1, $this->connection->inserts);
        self::assertSame(0, $this->store->countOpen(ListingId::of('L-1')));
    }

    public function testAnAddedResponseNeverReplacesAnotherEvenInATransactionOfTheApplication(): void
    {
        self::assertTrue($this->store->add($this->pending('R-1', 'L-1', 'bob')));

        $this->connection->beginTransaction();
        self::assertFalse($this->store->add($this->pending('R-1', 'L-2', 'cat')));
        self::assertTrue($this->store->add($this->pending('R-2', 'L-2', 'cat')));
        $this->connection->commit();

        self::assertSame('bob', $this->store->get(ResponseId::of('R-1'))?->respondent->value);
        self::assertSame('L-1', $this->store->get(ResponseId::of('R-1'))->listing->value);
        self::assertSame('cat', $this->store->get(ResponseId::of('R-2'))?->respondent->value);
    }

    public function testTheDefaultPrefix(): void
    {
        $store = new DbalResponses(MatchmakingDatabase::connect());
        $store->save($this->pending('R-1', 'L-1', 'bob'));

        self::assertSame(1, $store->countOpen(ListingId::of('L-1')));
    }

    public function testAResponseTheBundleDidNotWriteIsRefused(): void
    {
        $this->store->save($this->pending('R-1', 'L-1', 'bob'));
        $this->connection->update('app_partners_response', ['status' => 'lost'], ['id' => 'R-1']);

        $this->expectExceptionObject(StoredRowUnreadable::column('app_partners_response', 'status'));

        $this->store->get(ResponseId::of('R-1'));
    }

    public function testAResponsePhilListingsRefusesIsRefused(): void
    {
        $this->store->save($this->pending('R-1', 'L-1', 'bob'));
        $this->connection->update('app_partners_response', ['respondent' => '-bob'], ['id' => 'R-1']);

        $this->expectExceptionObject(new StoredRowUnreadable('A row of "app_partners_response" holds values matchmaking does not write.'));

        $this->store->get(ResponseId::of('R-1'));
    }

    private function pending(string $id, string $listing, string $respondent): Response
    {
        return Response::pending(ResponseId::of($id), ListingId::of($listing), MemberId::of($respondent), $this->at);
    }
}
