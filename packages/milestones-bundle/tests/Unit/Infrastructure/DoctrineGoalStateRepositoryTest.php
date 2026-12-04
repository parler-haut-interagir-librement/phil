<?php

declare(strict_types=1);

namespace Phil\MilestonesBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Phil\Milestones\Exception\InvalidUnlock;
use Phil\Milestones\Unlocks;
use Phil\MilestonesBundle\Domain\Model\GoalRecord;
use Phil\MilestonesBundle\Domain\ValueObject\GoalState;
use Phil\MilestonesBundle\Infrastructure\Doctrine\DoctrineGoalStateRepository;
use Phil\MilestonesBundle\Tests\Unit\Fixture\InsertFirstMiddleware;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Clock\MockClock;
use UnexpectedValueException;

/**
 * The goals' rows on SQLite in memory, their table created from the mapping.
 */
#[CoversClass(DoctrineGoalStateRepository::class)]
#[CoversClass(GoalRecord::class)]
final class DoctrineGoalStateRepositoryTest extends TestCase
{
    private Connection $connection;

    private EntityManager $entityManager;

    private MockClock $clock;

    private DoctrineGoalStateRepository $states;

    protected function setUp(): void
    {
        $this->open(new Configuration());
    }

    private function open(Configuration $dbal): void
    {
        $configuration = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 3).'/src/Domain/Model'], true);
        $configuration->enableNativeLazyObjects(true);

        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], $dbal);
        $this->entityManager = new EntityManager($this->connection, $configuration);
        new SchemaTool($this->entityManager)->createSchema($this->entityManager->getMetadataFactory()->getAllMetadata());
        $this->clock = new MockClock('2026-12-01 15:00:00 UTC');
        $this->states = new DoctrineGoalStateRepository($this->connection, $this->clock);
    }

    private function number(string $sql): int
    {
        $value = $this->connection->fetchOne($sql);
        self::assertIsNumeric($value);

        return (int) $value;
    }

    private function unlocked(): Unlocks
    {
        return Unlocks::none()->with('ten', new DateTimeImmutable('2026-12-01 15:00:00 UTC'));
    }

    public function testAGoalWithoutARowStandsAtItsInitialState(): void
    {
        self::assertTrue($this->states->state('members')->equals(GoalState::initial()));
        self::assertSame(0, $this->number('SELECT COUNT(*) FROM '.GoalRecord::TABLE));
    }

    public function testTheFirstChangeInsertsTheRowAndTheNextOnesUpdateIt(): void
    {
        $saved = $this->states->exclusively('members', fn (GoalState $state): GoalState => new GoalState($state->value + 12, $this->unlocked()));

        self::assertSame(12, $saved->value);
        self::assertTrue($this->states->state('members')->equals(new GoalState(12, $this->unlocked())));

        $this->clock->modify('+1 hour');
        $this->states->exclusively('members', static fn (GoalState $state): GoalState => new GoalState($state->value + 3, $state->unlocks));

        $record = $this->entityManager->find(GoalRecord::class, 'members');
        self::assertInstanceOf(GoalRecord::class, $record);
        self::assertSame('members', $record->goalId);
        self::assertSame(15, $record->value());
        self::assertSame(['ten'], $record->unlocks()->ids());
        self::assertSame(2, $record->claims());
        self::assertSame('2026-12-01 16:00', $record->updatedAt()->format('Y-m-d H:i'));
        self::assertFalse($this->connection->isTransactionActive());
    }

    public function testAChangeUpdatesOnlyItsOwnGoal(): void
    {
        $this->states->exclusively('guests', static fn (GoalState $state): GoalState => new GoalState(4, $state->unlocks));
        $this->states->exclusively('members', static fn (GoalState $state): GoalState => new GoalState(5, $state->unlocks));

        $this->clock->modify('+1 day');

        $this->states->exclusively('members', static fn (GoalState $state): GoalState => new GoalState(6, $state->unlocks));

        self::assertSame(4, $this->states->state('guests')->value);
        self::assertSame(6, $this->states->state('members')->value);
        self::assertSame('2026-12-01 15:00:00', $this->connection->fetchOne('SELECT updated_at FROM '.GoalRecord::TABLE." WHERE id = 'guests'"));
    }

    public function testAStateUnchangedIsNotWritten(): void
    {
        $this->states->exclusively('members', static fn (GoalState $state): GoalState => new GoalState(5, $state->unlocks));
        $this->clock->modify('+1 day');

        $this->states->exclusively('members', static fn (GoalState $state): GoalState => new GoalState(5, Unlocks::none()));

        self::assertSame('2026-12-01 15:00:00', $this->connection->fetchOne('SELECT updated_at FROM '.GoalRecord::TABLE));
    }

    public function testANewRecordHoldsNothing(): void
    {
        $record = new GoalRecord('members', new DateTimeImmutable('2026-12-01'));

        self::assertSame([0, 0, []], [$record->value(), $record->claims(), $record->unlocks()->ids()]);
    }

    public function testAFailedWorkLeavesTheStateAsItWas(): void
    {
        $this->states->exclusively('members', static fn (GoalState $state): GoalState => new GoalState(5, $state->unlocks));

        try {
            $this->states->exclusively('members', static fn (): GoalState => throw new RuntimeException('refused'));
            self::fail('The work threw.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('refused', $runtimeException->getMessage());
        }

        self::assertSame(5, $this->states->state('members')->value);
        self::assertSame(1, $this->number('SELECT claims FROM '.GoalRecord::TABLE));
        self::assertFalse($this->connection->isTransactionActive());
    }

    public function testAFailedFirstWorkLeavesNoRow(): void
    {
        try {
            $this->states->exclusively('members', static fn (): GoalState => throw new RuntimeException('refused'));
        } catch (RuntimeException) {
        }

        self::assertSame(0, $this->number('SELECT COUNT(*) FROM '.GoalRecord::TABLE));
    }

    public function testARowAnotherRequestInsertedFirstIsUsed(): void
    {
        $middleware = new InsertFirstMiddleware();
        $dbal = new Configuration();
        $dbal->setMiddlewares([$middleware]);
        $this->open($dbal);

        $saved = $this->states->exclusively('members', static fn (GoalState $state): GoalState => new GoalState($state->value + 1, $state->unlocks));

        self::assertSame(1, $middleware->inserted);
        self::assertSame(1, $saved->value);
        self::assertSame(1, $this->states->state('members')->value);
        self::assertSame(1, $this->number('SELECT COUNT(*) FROM '.GoalRecord::TABLE));
        self::assertFalse($this->connection->isTransactionActive());
    }

    public function testTheWorkRunsInsideTheCallersTransaction(): void
    {
        $this->connection->beginTransaction();
        $this->states->exclusively('members', static fn (GoalState $state): GoalState => new GoalState(9, $state->unlocks));
        self::assertTrue($this->connection->isTransactionActive());
        $this->connection->rollBack();

        self::assertSame(0, $this->states->state('members')->value);
    }

    public function testDamagedUnlocksAreNeverReadAsFewer(): void
    {
        $this->connection->insert(GoalRecord::TABLE, ['id' => 'members', 'counter_value' => 3, 'unlocks' => '{"unlocked":[', 'claims' => 0, 'updated_at' => '2026-12-01 15:00:00']);

        $this->expectException(InvalidUnlock::class);

        $this->states->state('members');
    }

    public function testARowWithoutACounterValueIsRefused(): void
    {
        $this->connection->executeStatement('DROP TABLE '.GoalRecord::TABLE);
        $this->connection->executeStatement('CREATE TABLE '.GoalRecord::TABLE.' (id VARCHAR(64) PRIMARY KEY, counter_value VARCHAR(10), unlocks TEXT, claims INTEGER, updated_at DATETIME)');
        $this->connection->insert(GoalRecord::TABLE, ['id' => 'members', 'counter_value' => 'many', 'unlocks' => Unlocks::none()->toString(), 'claims' => 0, 'updated_at' => '2026-12-01 15:00:00']);

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessageIs('The row of a goal holds no counter value or no unlocks in the table "phil_milestones_goal".');

        $this->states->state('members');
    }

    public function testARowWithoutUnlocksIsRefused(): void
    {
        $this->connection->executeStatement('DROP TABLE '.GoalRecord::TABLE);
        $this->connection->executeStatement('CREATE TABLE '.GoalRecord::TABLE.' (id VARCHAR(64) PRIMARY KEY, counter_value BIGINT, unlocks TEXT NULL, claims INTEGER, updated_at DATETIME)');
        $this->connection->insert(GoalRecord::TABLE, ['id' => 'members', 'counter_value' => 4, 'unlocks' => null, 'claims' => 0, 'updated_at' => '2026-12-01 15:00:00']);

        $this->expectException(UnexpectedValueException::class);

        $this->states->state('members');
    }
}
