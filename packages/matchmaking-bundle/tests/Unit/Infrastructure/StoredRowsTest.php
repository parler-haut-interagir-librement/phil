<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use Phil\MatchmakingBundle\Domain\Exception\StoredRowUnreadable;
use Phil\MatchmakingBundle\Infrastructure\Doctrine\MatchmakingTables;
use Phil\MatchmakingBundle\Infrastructure\Doctrine\StoredRows;
use Phil\MatchmakingBundle\Tests\Unit\Fixture\MatchmakingDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(StoredRows::class)]
#[CoversClass(StoredRowUnreadable::class)]
#[UsesClass(MatchmakingTables::class)]
final class StoredRowsTest extends TestCase
{
    private const string TABLE = 'phil_matchmaking_response';

    public function testAnUpsertInsertsOnceThenUpdates(): void
    {
        $connection = MatchmakingDatabase::connect();

        StoredRows::upsert($connection, self::TABLE, ['id' => 'R-1'], $this->values('pending'));
        StoredRows::upsert($connection, self::TABLE, ['id' => 'R-1'], $this->values('accepted'));

        self::assertSame(1, $connection->inserts);
        self::assertSame([['id' => 'R-1', 'status' => 'accepted']], $connection->fetchAllAssociative('SELECT id, status FROM '.self::TABLE));
    }

    public function testARowThatHeldTheValuesAlreadyIsUpdatedAfterTheRefusedInsert(): void
    {
        $connection = MatchmakingDatabase::connect();
        StoredRows::upsert($connection, self::TABLE, ['id' => 'R-1'], $this->values('pending'));
        // As MySQL answers an UPDATE that changes nothing, then a concurrent request's INSERT that came first.
        $connection->unchangedUpdates = 1;

        $connection->beginTransaction();
        StoredRows::upsert($connection, self::TABLE, ['id' => 'R-1'], $this->values('declined'));
        $connection->commit();

        self::assertSame(2, $connection->inserts);
        self::assertSame([['id' => 'R-1', 'status' => 'declined']], $connection->fetchAllAssociative('SELECT id, status FROM '.self::TABLE));
    }

    public function testAnInsertAnswersWhetherItWroteTheRow(): void
    {
        $connection = MatchmakingDatabase::connect();

        self::assertTrue(StoredRows::insert($connection, self::TABLE, ['id' => 'R-1'] + $this->values('pending')));
        self::assertFalse(StoredRows::insert($connection, self::TABLE, ['id' => 'R-1'] + $this->values('accepted')));
        self::assertSame([['id' => 'R-1', 'status' => 'pending']], $connection->fetchAllAssociative('SELECT id, status FROM '.self::TABLE));
    }

    public function testAnInstantIsWrittenInUtcToTheSecondAndReadBack(): void
    {
        $instant = new DateTimeImmutable('2026-12-09 07:00:00.75', new DateTimeZone('America/Toronto'));

        self::assertSame('2026-12-09 12:00:00', StoredRows::write($instant));
        self::assertSame('2026-12-09 12:00:00', StoredRows::writeOrNull($instant));
        self::assertNull(StoredRows::writeOrNull(null));
        self::assertSame('2026-12-09 12:00:00.000000 UTC', StoredRows::instant(['at' => '2026-12-09 12:00:00'], 'at', self::TABLE)->format('Y-m-d H:i:s.u T'));
        self::assertSame('2026-12-09 12:00:00 UTC', StoredRows::instant(['at' => '2026-12-09 12:00:00.000000+00'], 'at', self::TABLE)->format('Y-m-d H:i:s T'), 'PostgreSQL may answer with fractions and a zone.');
        self::assertSame('2026-12-09 12:00:00', StoredRows::instantOrNull(['at' => '2026-12-09 12:00:00'], 'at', self::TABLE)?->format('Y-m-d H:i:s'));
        self::assertNull(StoredRows::instantOrNull(['at' => null], 'at', self::TABLE));
        self::assertNull(StoredRows::instantOrNull([], 'at', self::TABLE));
    }

    #[TestWith([null])]
    #[TestWith([1_797_000_000])]
    #[TestWith(['tomorrow'])]
    public function testAnInstantTheBundleDidNotWriteIsRefused(mixed $value): void
    {
        $this->expectExceptionObject(new StoredRowUnreadable('The column "at" of a row of "phil_matchmaking_response" holds a value matchmaking does not write.'));

        StoredRows::instant(['at' => $value], 'at', self::TABLE);
    }

    public function testTextIsReadAsItIs(): void
    {
        self::assertSame('', StoredRows::text(['note' => ''], 'note', self::TABLE));
        self::assertSame('note', StoredRows::textOrNull(['note' => 'note'], 'note', self::TABLE));
        self::assertNull(StoredRows::textOrNull(['note' => null], 'note', self::TABLE));
        self::assertNull(StoredRows::textOrNull([], 'note', self::TABLE));

        $this->expectExceptionObject(StoredRowUnreadable::column(self::TABLE, 'note'));

        StoredRows::textOrNull(['note' => 5], 'note', self::TABLE);
    }

    public function testTextThatIsMissingIsRefused(): void
    {
        $this->expectExceptionObject(StoredRowUnreadable::column(self::TABLE, 'note'));

        StoredRows::text([], 'note', self::TABLE);
    }

    public function testAnIntegerIsReadFromANumberOrItsDigits(): void
    {
        self::assertSame(7, StoredRows::integer(['n' => 7], 'n', self::TABLE));
        self::assertSame(7, StoredRows::integer(['n' => '7'], 'n', self::TABLE));
        self::assertSame(-1, StoredRows::integer(['n' => '-1'], 'n', self::TABLE));
        self::assertSame(123_456_789_012_345_678, StoredRows::integer(['n' => '123456789012345678'], 'n', self::TABLE));
        self::assertSame(16, StoredRows::integerOrNull(['n' => '16'], 'n', self::TABLE));
        self::assertNull(StoredRows::integerOrNull(['n' => null], 'n', self::TABLE));
        self::assertNull(StoredRows::integerOrNull([], 'n', self::TABLE));
    }

    #[TestWith(['seven'])]
    #[TestWith(['7 '])]
    #[TestWith(["7\n"])]
    #[TestWith([' 7'])]
    #[TestWith(['7.5'])]
    #[TestWith(['1234567890123456789'])]
    #[TestWith([''])]
    #[TestWith([7.0])]
    #[TestWith([null])]
    public function testAnIntegerTheBundleDidNotWriteIsRefused(mixed $value): void
    {
        $this->expectExceptionObject(StoredRowUnreadable::column(self::TABLE, 'n'));

        StoredRows::integer(['n' => $value], 'n', self::TABLE);
    }

    /**
     * @return array<string, string>
     */
    private function values(string $status): array
    {
        return ['listing' => 'L-1', 'respondent' => 'bob', 'status' => $status, 'sent_at' => '2026-12-09 12:00:00'];
    }
}
