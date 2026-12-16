<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\TableNotFoundException;
use Doctrine\DBAL\Schema\Schema;
use Override;
use Phil\ElectionsBundle\Domain\Enum\DecisionKind;
use Phil\ElectionsBundle\Domain\Exception\InvalidElection;
use Phil\ElectionsBundle\Domain\Model\Election;
use Phil\ElectionsBundle\Domain\Repository\ElectionRepository;
use Phil\ElectionsBundle\Domain\ValueObject\Decision;
use Phil\ElectionsBundle\Infrastructure\Doctrine\DbalElectionRepository;
use Phil\ElectionsBundle\Infrastructure\Doctrine\ElectionTables;
use Phil\ElectionsBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\ElectionsBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use Throwable;

#[CoversClass(DbalElectionRepository::class)]
#[CoversClass(ElectionTables::class)]
final class DbalElectionRepositoryTest extends RepositoryContract
{
    use AssertsThrown;

    private Connection $connection;

    #[Override]
    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        foreach (ElectionTables::configure(Schema::editor()->create(), $this->connection->getDatabasePlatform())->toSql($this->connection->getDatabasePlatform()) as $sql) {
            $this->connection->executeStatement($sql);
        }
    }

    #[Override]
    protected function store(): ElectionRepository
    {
        return new DbalElectionRepository($this->connection);
    }

    #[Override]
    protected function refresh(): void
    {
    }

    public function testEachDecisionIsKeyedByTheRevisionItsWriteGave(): void
    {
        $store = $this->store();
        $election = $this->election(self::E1, '2026-12-04 10:00:00');
        $election->record(Decision::byManager(DecisionKind::Created, 'boss', new DateTimeImmutable('2026-12-04 10:00:00 UTC')));

        $store->insert($election);
        $election->record(Decision::byManager(DecisionKind::Revised, 'boss', new DateTimeImmutable('2026-12-04 11:00:00 UTC')));
        $election->record(Decision::byManager(DecisionKind::Announced, 'boss', new DateTimeImmutable('2026-12-04 11:00:00 UTC')));

        $store->update($election);
        $election->record(Decision::bySchedule(DecisionKind::NominationsOpened, new DateTimeImmutable('2026-12-05 00:00:00 UTC')));
        $store->update($election);

        self::assertSame(
            ['0 0 created', '1 0 revised', '1 1 announced', '2 0 nominations_opened'],
            $this->connection->fetchFirstColumn("SELECT revision || ' ' || line || ' ' || kind FROM ".ElectionTables::DECISIONS.' ORDER BY revision, line'),
        );
    }

    public function testNothingIsLeftInATransaction(): void
    {
        $store = $this->store();
        $election = $this->election(self::E1, '2026-12-04 10:00:00');
        $store->insert($election);
        $store->addCandidacy($election, $this->candidacy(self::C1, self::E1, 'ann', '2026-12-05 10:00:00'));
        $store->addCandidacy($election, $this->candidacy(self::C2, self::E1, 'ann', '2026-12-05 10:00:00'));
        $store->updateCandidacies($election, $this->candidacy(self::C3, self::E1, 'cat', '2026-12-05 10:00:00'));

        self::assertFalse($this->connection->isTransactionActive());
    }

    public function testAnotherErrorIsThrownAfterTheRollback(): void
    {
        $store = $this->store();
        $election = $this->election(self::E1, '2026-12-04 10:00:00');
        $store->insert($election);
        $this->connection->executeStatement('DROP TABLE '.ElectionTables::CANDIDACIES);

        self::assertThrown(TableNotFoundException::class, null, fn (): bool => $store->addCandidacy($election, $this->candidacy(self::C1, self::E1, 'ann', '2026-12-05 10:00:00')));
        self::assertFalse($this->connection->isTransactionActive());
        self::assertSame(0, $election->revision());
        self::assertSame(0, $store->find(self::E1)?->revision());
    }

    public function testAStoredRowThatIsNotOneIsRefused(): void
    {
        $store = $this->store();
        $store->insert($this->election(self::E1, '2026-12-04 10:00:00'));

        $this->connection->executeStatement('UPDATE '.ElectionTables::ELECTIONS." SET questions = 'nope'");
        self::assertThrown(InvalidElection::class, 'A stored list is not JSON.', static fn (): ?Election => $store->find(self::E1));

        $this->connection->executeStatement('UPDATE '.ElectionTables::ELECTIONS." SET questions = '\"text\"'");
        self::assertThrown(InvalidElection::class, 'A stored list is not JSON.', static fn (): ?Election => $store->find(self::E1));

        $this->connection->executeStatement('UPDATE '.ElectionTables::ELECTIONS." SET questions = '[]', seats = 'two'");
        self::assertThrown(InvalidElection::class, 'A stored column holds a whole number.', static fn (): ?Election => $store->find(self::E1));

        $this->connection->executeStatement('UPDATE '.ElectionTables::ELECTIONS." SET seats = '2', elected = '[[1]]'");
        self::assertThrown(InvalidElection::class, 'A stored list is not JSON.', static fn (): ?Election => $store->find(self::E1));

        $this->connection->executeStatement('UPDATE '.ElectionTables::ELECTIONS." SET elected = '[true]'");
        self::assertThrown(InvalidElection::class, 'A stored column holds a text.', static fn (): ?Election => $store->find(self::E1));

        $this->connection->executeStatement('UPDATE '.ElectionTables::ELECTIONS." SET elected = '[12]', created_at = 'never'");
        self::assertThrown(Throwable::class, null, static fn (): ?Election => $store->find(self::E1));
    }

    public function testNumbersReadAsTextAreKept(): void
    {
        $store = $this->store();
        $store->insert($this->election(self::E1, '2026-12-04 10:00:00'));

        $this->connection->executeStatement('UPDATE '.ElectionTables::ELECTIONS." SET seats = '3', revision = '-0', elected = '[12]'");

        $read = $store->find(self::E1);

        self::assertSame(3, $read?->seats());
        self::assertSame(['12'], $read->elected());
        self::assertSame(0, $read->revision());
    }

    public function testListsAreStoredAsReadableJson(): void
    {
        $store = $this->store();
        $election = new Election(self::E1, 'forum', 'Moderators 2027', null, 2, World::schedule(), ['And/or, café?'], true, 'boss', new DateTimeImmutable('2026-12-04 10:00:00 UTC'));
        $store->insert($election);

        self::assertSame('["And/or, café?"]', $this->connection->fetchOne('SELECT questions FROM '.ElectionTables::ELECTIONS));

        $this->connection->executeStatement('UPDATE '.ElectionTables::ELECTIONS.' SET elected = \'{"3":"'.self::C1.'"}\'');

        self::assertSame([self::C1], $store->find(self::E1)?->elected());
    }
}
