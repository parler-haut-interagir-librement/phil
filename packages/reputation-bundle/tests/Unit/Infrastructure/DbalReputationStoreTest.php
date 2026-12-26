<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Override;
use Phil\ReputationBundle\Application\Exception\StoredEntryUnreadable;
use Phil\ReputationBundle\Application\SerialVote;
use Phil\ReputationBundle\Infrastructure\Doctrine\DbalLedgerTransaction;
use Phil\ReputationBundle\Infrastructure\Doctrine\DbalReputationStore;
use Phil\ReputationBundle\Infrastructure\Doctrine\ReputationTables;
use Phil\ReputationBundle\Tests\Unit\Fixture\StoreContract;
use Phil\ReputationBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(DbalReputationStore::class)]
#[CoversClass(DbalLedgerTransaction::class)]
#[CoversClass(ReputationTables::class)]
#[CoversClass(SerialVote::class)]
#[CoversClass(StoredEntryUnreadable::class)]
final class DbalReputationStoreTest extends StoreContract
{
    #[Override]
    protected function connect(): Connection
    {
        return DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
    }

    /**
     * SQLite keeps a text in any column: what a hand, or another program, may have written.
     */
    #[DataProvider('unreadable')]
    public function testAValueTheBundleNeverWritesIsNamed(string $column, string $value): void
    {
        $this->store->add($this->entry('a1', 'ada', 'bob'));
        $this->connection->update(ReputationTables::entries(self::PREFIX), [$column => $value], ['entry_id' => 'a1']);

        $this->expectExceptionObject(StoredEntryUnreadable::column('phil_reputation_it_entry', $column));
        $this->store->entriesOf('ada');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function unreadable(): iterable
    {
        yield 'type' => ['entry_type', 'downvote'];
        yield 'points' => ['points', 'ten'];
        yield 'points too long' => ['points', '1e40'];
        yield 'instant' => ['recorded_at', 'yesterday'];
        yield 'capped' => ['capped', 'yes'];
        yield 'annulled' => ['annulled', 'no'];
    }

    /**
     * Some drivers give the numbers as texts.
     */
    #[DataProvider('numbers')]
    public function testTheNumbersOfADriver(mixed $number, ?int $read): void
    {
        $connection = self::createStub(Connection::class);
        $connection->method('getDatabasePlatform')->willReturn($this->connection->getDatabasePlatform());
        $connection->method('fetchAllAssociative')->willReturn([['given_by' => 'bob', 'member' => 'ada', 'ledger_day' => '2026-12-26', 'recognitions' => $number]]);
        $store = new DbalReputationStore($connection);

        if (null === $read) {
            $this->expectExceptionObject(StoredEntryUnreadable::column('phil_reputation_entry', 'recognitions'));
        }

        self::assertSame($read, $store->latest()[0]->recognitions ?? null);
    }

    /**
     * @return iterable<string, array{mixed, int|null}>
     */
    public static function numbers(): iterable
    {
        yield 'an integer' => [5, 5];
        yield 'a text' => ['5', 5];
        yield 'a negative text' => ['-5', -5];
        yield '18 digits' => [str_repeat('9', 18), 999_999_999_999_999_999];
        yield '19 digits' => [str_repeat('9', 19), null];
        yield 'a line break' => ["5\n", null];
        yield 'something before' => ['a5', null];
        yield 'a decimal' => [5.0, null];
        yield 'nothing' => [null, null];
    }

    #[DataProvider('texts')]
    public function testATextThatIsNoneIsNamed(?int $value): void
    {
        $connection = self::createStub(Connection::class);
        $connection->method('fetchFirstColumn')->willReturn([$value]);
        $this->expectExceptionObject(StoredEntryUnreadable::column('phil_reputation_entry', 'member'));
        new DbalReputationStore($connection)->membersRecognizedBy('bob');
    }

    /**
     * @return iterable<string, array{int|null}>
     */
    public static function texts(): iterable
    {
        yield 'a number' => [42];
        yield 'nothing' => [null];
    }

    public function testTheListOfSerialVotesIsBounded(): void
    {
        for ($i = 1; $i <= 501; ++$i) {
            $this->store->add($this->entry('s'.$i, 'member-'.$i, 'bob')->annul());
        }

        self::assertCount(100, $this->store->latest());
        self::assertCount(500, $this->store->latest(500));
    }

    public function testTheDefaultTable(): void
    {
        $connection = World::database();
        new DbalReputationStore($connection)->add($this->entry('a1', 'ada', 'bob'));

        self::assertEquals(1, $connection->fetchOne('SELECT COUNT(*) FROM phil_reputation_entry'));
    }
}
