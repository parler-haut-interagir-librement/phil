<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Tests\Unit\Fixture;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use LogicException;
use Override;
use Phil\Reputation\Contract\ReputationStoreInterface;
use Phil\Reputation\Entry;
use Phil\Reputation\EntryType;
use Phil\Reputation\InMemoryReputationStore;
use Phil\Reputation\RecognitionKind;
use Phil\Reputation\ReputationRules;
use Phil\ReputationBundle\Application\Recognitions;
use Phil\ReputationBundle\Application\SerialVote;
use Phil\ReputationBundle\Infrastructure\Doctrine\DbalLedgerTransaction;
use Phil\ReputationBundle\Infrastructure\Doctrine\DbalReputationStore;
use Phil\ReputationBundle\Infrastructure\Doctrine\ReputationTables;
use PHPUnit\Framework\TestCase;

/**
 * What the ledger in Doctrine keeps, on each database: the same as the one in memory, entry for entry.
 */
abstract class StoreContract extends TestCase
{
    /** The table of these tests only, since a server is shared with the tests of other packages. */
    public const string PREFIX = 'phil_reputation_it_';

    protected Connection $connection;

    protected DbalReputationStore $store;

    abstract protected function connect(): Connection;

    #[Override]
    protected function setUp(): void
    {
        $this->connection = $this->connect();
        $this->connection->executeStatement('DROP TABLE IF EXISTS '.ReputationTables::entries(self::PREFIX));
        World::createTable($this->connection, self::PREFIX);
        $this->store = new DbalReputationStore($this->connection, self::PREFIX);
    }

    #[Override]
    protected function tearDown(): void
    {
        if (isset($this->connection)) {
            $this->connection->executeStatement('DROP TABLE IF EXISTS '.ReputationTables::entries(self::PREFIX));
            $this->connection->close();
        }
    }

    public function testTheSameLedgerAsInMemory(): void
    {
        $memory = new InMemoryReputationStore();

        foreach ([$memory, $this->store] as $store) {
            $this->fill($store);
        }

        foreach (['ada', 'Ada', 'bob', 'mod'] as $member) {
            self::assertEquals($memory->entriesOf($member), $this->store->entriesOf($member), $member);
            self::assertEqualsCanonicalizing($memory->membersRecognizedBy($member), $this->store->membersRecognizedBy($member), $member);
        }

        self::assertEquals($memory->find('a1'), $this->store->find('a1'));
        self::assertNotInstanceOf(Entry::class, $this->store->find('A1'));
        self::assertEquals($memory->recognitionsBetween('bob', 'ada', '2026-12-26'), $this->store->recognitionsBetween('bob', 'ada', '2026-12-26'));
        self::assertCount(2, $this->store->recognitionsBetween('bob', 'ada', '2026-12-26'));

        foreach ([$memory, $this->store] as $store) {
            $store->remove('a1');
            $store->remove('absent');
        }

        self::assertSame(['c1', 'b1', 'n1'], $this->ids('ada'));

        foreach ([$memory, $this->store] as $store) {
            $store->forgetMember('Ada');
        }

        self::assertSame([], $this->ids('Ada'));
        self::assertSame(['c1', 'b1', 'n1'], $this->ids('ada'));

        foreach ([$memory, $this->store] as $store) {
            $store->forgetBy('bob');
        }

        self::assertEquals($memory->entriesOf('ada'), $this->store->entriesOf('ada'));
        self::assertSame(['c1'], $this->ids('ada'));
    }

    public function testAnEntryRecordedLateTakesThePlaceOfItsInstant(): void
    {
        $this->store->add($this->entry('noon', 'ada', 'bob'));
        $this->store->add(new Entry('eleven', EntryType::Recognition, 'ada', 10, true, 'bob', new DateTimeImmutable('2026-12-26 11:00:00 UTC'), '2026-12-26', kind: 'helpful', subject: 'answer:2'));

        $ids = static fn (array $entries): array => array_column($entries, 'id');
        self::assertSame(['eleven', 'noon'], $ids($this->store->givenBy('bob')));
        self::assertSame(['eleven', 'noon'], $ids($this->store->recognitionsBetween('bob', 'ada', '2026-12-26')));
    }

    /**
     * What a query written by hand counts on.
     */
    public function testTheTwoSwitchesAreKeptAsZeroAndOne(): void
    {
        $this->store->add($this->entry('a1', 'ada', 'bob'));
        $this->store->add(new Entry('c1', EntryType::Correction, 'ada', -5, false, 'mod', new DateTimeImmutable('2026-12-26 12:00:00 UTC'), '2026-12-26', reason: 'Merged')->annul());

        self::assertEquals([['capped' => 1, 'annulled' => 0], ['capped' => 0, 'annulled' => 1]], $this->connection->fetchAllAssociative('SELECT capped, annulled FROM '.ReputationTables::entries(self::PREFIX).' ORDER BY position'));
    }

    public function testEntriesOfASameSecondKeepTheirOrderAndAReplacedOneItsPlace(): void
    {
        $this->fill($this->store);
        self::assertSame(['c1', 'a1', 'b1', 'n1'], $this->ids('ada'));

        $first = $this->store->find('a1');
        self::assertInstanceOf(Entry::class, $first);
        $this->store->add($first->annul());

        self::assertSame(['c1', 'a1', 'b1', 'n1'], $this->ids('ada'));
        self::assertTrue($this->store->find('a1')?->annulled);
    }

    /**
     * On MySQL and MariaDB, the usual collations ignore the case, the accents and the spaces at the end.
     */
    public function testMembersThatLookAlikeStayApart(): void
    {
        foreach (['bob', 'Bob', 'bób', 'bob '] as $index => $member) {
            $this->store->add($this->entry('id-'.$index, $member, 'peer'));
        }

        foreach (['bob', 'Bob', 'bób', 'bob '] as $index => $member) {
            self::assertSame(['id-'.$index], $this->ids($member), $member);
        }
    }

    public function testAnInstantIsKeptInUtc(): void
    {
        $this->store->add(new Entry('t1', EntryType::Recognition, 'ada', 10, true, 'bob', new DateTimeImmutable('2026-06-01 08:30:15.75 America/Toronto'), '2026-06-01', kind: 'helpful', subject: 'answer:1'));

        self::assertSame('2026-06-01 12:30:15.000000 UTC', $this->store->find('t1')?->at->format('Y-m-d H:i:s.u T'));
    }

    public function testTheLongestValuesFit(): void
    {
        $entry = new Entry(str_repeat('f', 64), EntryType::Correction, str_repeat('é', 95).'a', -100_000, false, str_repeat('b', 191), new DateTimeImmutable('2026-12-26 12:00:00 UTC'), '2026-12-26', reason: str_repeat('🎲', 500));
        $this->store->add($entry);

        self::assertEquals($entry, $this->store->find($entry->id));
    }

    public function testAnEntryIsReplacedInsideAnOpenTransaction(): void
    {
        $this->store->add($this->entry('a1', 'ada', 'bob'));
        $replaced = $this->entry('a1', 'ada', 'bob')->annul();
        $this->connection->transactional(fn () => $this->store->add($replaced));

        self::assertEquals([$replaced], $this->store->entriesOf('ada'));
    }

    public function testAChangeThatFailsLeavesTheLedgerAsItWas(): void
    {
        $transaction = new DbalLedgerTransaction($this->connection);

        try {
            $transaction->run(function (): void {
                $this->store->add($this->entry('a1', 'ada', 'bob'));

                throw new LogicException('Down');
            });
        } catch (LogicException) {
            self::assertSame([], $this->ids('ada'));
        }

        self::assertSame('done', $transaction->run(function (): string {
            $this->store->add($this->entry('a1', 'ada', 'bob'));

            return 'done';
        }));
        self::assertSame(['a1'], $this->ids('ada'));
    }

    public function testTheSerialVotesTheLatestDayFirst(): void
    {
        $id = 0;

        foreach ([['zoe', 'ada', '2026-12-24'], ['bob', 'cleo', '2026-12-26'], ['bob', 'ada', '2026-12-26'], ['bob', 'ada', '2026-12-26'], ['ada', 'bob', '2026-12-26']] as [$by, $member, $day]) {
            $this->store->add(new Entry('s'.++$id, EntryType::Recognition, $member, 10, true, $by, new DateTimeImmutable($day.' 12:00:00 UTC'), $day, true, 'helpful', 'answer:'.$id));
        }

        $this->store->add($this->entry('counted', 'ada', 'bob'));
        $expected = [new SerialVote('ada', 'bob', '2026-12-26', 1), new SerialVote('bob', 'ada', '2026-12-26', 2), new SerialVote('bob', 'cleo', '2026-12-26', 1), new SerialVote('zoe', 'ada', '2026-12-24', 1)];

        self::assertEquals($expected, $this->store->latest());
        self::assertEquals(\array_slice($expected, 0, 2), $this->store->latest(2));
    }

    public function testAMemberIsForgottenWithWhatTheyGave(): void
    {
        $this->fill($this->store);
        $this->store->add(new Entry('c2', EntryType::Correction, 'cleo', 5, false, 'max', new DateTimeImmutable('2026-12-26 12:00:00 UTC'), '2026-12-26', reason: 'Thanks'));
        $recognitions = $this->recognitions();
        $this->store->redactCorrector('mod');
        self::assertSame('max', $this->store->find('c2')?->by);
        $recognitions->forget('bob');

        self::assertSame([['c1', DbalReputationStore::ERASED]], array_map(static fn (Entry $entry): array => [$entry->id, $entry->by], $this->store->entriesOf('ada')));
        self::assertSame([], $this->store->givenBy('bob'));
        self::assertSame([], $this->store->givenBy('mod'));
    }

    protected function recognitions(): Recognitions
    {
        return new World($this->store, new ReputationRules([new RecognitionKind('helpful', 10)]), transaction: new DbalLedgerTransaction($this->connection))->recognitions;
    }

    /**
     * @return list<string>
     */
    protected function ids(string $member): array
    {
        return array_map(static fn (Entry $entry): string => $entry->id, $this->store->entriesOf($member));
    }

    protected function entry(string $id, string $member, string $by): Entry
    {
        return new Entry($id, EntryType::Recognition, $member, 10, true, $by, new DateTimeImmutable('2026-12-26 12:00:00 UTC'), '2026-12-26', kind: 'helpful', subject: 'answer:1');
    }

    private function fill(ReputationStoreInterface $store): void
    {
        $noon = new DateTimeImmutable('2026-12-26 12:00:00 UTC');
        $store->add(new Entry('c1', EntryType::Correction, 'ada', -5, false, 'mod', new DateTimeImmutable('2026-12-25 23:59:59 UTC'), '2026-12-25', reason: "Merged,\n\"twice\""));
        $store->add($this->entry('a1', 'ada', 'bob'));
        $store->add(new Entry('b1', EntryType::Recognition, 'ada', 15, false, 'bob', $noon, '2026-12-26', kind: 'accepted', subject: 'answer:2'));
        $store->add(new Entry('n1', EntryType::NotHelpful, 'ada', 0, false, 'bob', $noon, '2026-12-26', subject: 'answer:3'));
        $store->add($this->entry('d1', 'Ada', 'bob'));
        $store->add($this->entry('e1', 'bob', 'Bob'));
    }
}
