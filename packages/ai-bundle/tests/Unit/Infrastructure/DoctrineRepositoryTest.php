<?php

declare(strict_types=1);

namespace Phil\AiBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Column;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\AiBundle\Domain\Journal\KeySource;
use Phil\AiBundle\Domain\Model\JournalEntry;
use Phil\AiBundle\Domain\Repository\JournalRepository;
use Phil\AiBundle\Domain\ValueObject\Subject;
use Phil\AiBundle\Domain\ValueObject\TaskKind;
use Phil\AiBundle\Infrastructure\Doctrine\DoctrineJournalRepository;
use Phil\AiBundle\Infrastructure\Privacy\AiJournalPrivacy;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Infrastructure\Testing\AssertsRawErasure;
use Phil\PrivacyBundle\Infrastructure\Testing\PersonalColumns;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The journal on SQLite in memory, its table created from the mapping, each row read back with the entity manager
 * cleared.
 */
#[CoversClass(DoctrineJournalRepository::class)]
#[CoversClass(JournalEntry::class)]
#[CoversClass(AiJournalPrivacy::class)]
final class DoctrineRepositoryTest extends RepositoryTestCase
{
    use AssertsRawErasure;

    private ?EntityManager $entityManager = null;

    public function testTheTableHoldsNoContent(): void
    {
        $this->repository();
        $schema = $this->entityManager?->getConnection()->createSchemaManager()->introspectSchema();

        self::assertNotNull($schema);
        $table = $schema->getTable(JournalEntry::TABLE);
        self::assertSame(['id'], $table->getPrimaryKey()?->getColumns());
        self::assertSame([
            'id' => [36, true], 'kind' => [64, true], 'subject' => [255, true], 'platform' => [64, true], 'model' => [128, true],
            'key_source' => [16, true], 'outcome' => [16, true], 'input_tokens' => [null, true], 'output_tokens' => [null, true],
            'cost_micros' => [null, true], 'currency' => [3, true], 'started_at' => [null, true], 'duration_ms' => [null, true],
            'decision' => [16, true], 'output' => [16, true], 'decided_at' => [null, false],
        ], array_merge(...array_map(static fn (Column $column): array => [$column->getName() => [$column->getLength(), $column->getNotnull()]], $table->getColumns())));
        self::assertSame(['subject', 'started_at'], $table->getIndex('phil_ai_journal_subject_started')->getColumns());
    }

    public function testATableThatFoldsCaseNeverListsNorErasesAnotherSubject(): void
    {
        $journal = $this->repository(foldingCase: true);
        $entry = static fn (string $id, string $subject, string $startedAt): JournalEntry => JournalEntry::failed($id, TaskKind::fromString('k'), Subject::fromString($subject), 'main', 'm', KeySource::Application, 'USD', new DateTimeImmutable($startedAt.' UTC'), 30);
        $journal->save($entry('t-1', 'Alice', '2026-11-06 10:00:00'));
        $journal->save($entry('t-2', 'alice', '2026-11-06 11:00:00'));
        $journal->save($entry('t-3', 'ALICE', '2026-11-06 12:00:00'));
        $this->clear();
        $alice = Subject::fromString('alice');

        self::assertSame([0 => 't-2'], array_map(static fn (JournalEntry $entry): string => $entry->id(), $journal->ofSubject($alice, new DateTimeImmutable('2026-01-01 UTC'), new DateTimeImmutable('2027-01-01 UTC'))));
        self::assertSame(1, $journal->eraseSubject($alice));
        $this->clear();

        self::assertSame(['t-1', null, 't-3'], [$journal->get('t-1')?->id(), $journal->get('t-2'), $journal->get('t-3')?->id()]);
    }

    public function testTheErasureLeavesNoEntryOfTheSubjectInTheRawRows(): void
    {
        $journal = $this->repository();
        $entry = static fn (string $id, string $subject): JournalEntry => JournalEntry::failed($id, TaskKind::fromString('k'), Subject::fromString($subject), 'main', 'm', KeySource::Application, 'USD', new DateTimeImmutable('2026-11-06 10:00:00 UTC'), 30);
        $journal->save($entry('t-1', 'ada-subject'));
        $journal->save($entry('t-2', 'ada-subject'));
        $journal->save($entry('t-3', 'linus'));
        $this->clear();
        $connection = $this->entityManager?->getConnection();
        self::assertNotNull($connection);

        self::assertErasureLeavesNoPersonalValue(
            $connection,
            new AiJournalPrivacy($journal),
            DataSubject::fromString('ada-subject'),
            PersonalColumns::named(JournalEntry::TABLE, JournalEntry::TABLE, ['subject'], ['subject' => 'ada-subject']),
        );
        self::assertSame(['t-3'], $connection->fetchFirstColumn('SELECT id FROM '.JournalEntry::TABLE));
    }

    /**
     * @param bool $foldingCase whether the subject compares as `NOCASE`, as a table under a collation that folds case
     */
    #[Override]
    protected function repository(bool $foldingCase = false): JournalRepository
    {
        $configuration = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 3).'/src/Domain/Model'], true);
        $configuration->enableNativeLazyObjects(true);

        $this->entityManager = new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), $configuration);

        if ($foldingCase) {
            $this->entityManager->getClassMetadata(JournalEntry::class)->getFieldMapping('subject')->options = ['collation' => 'NOCASE'];
        }

        new SchemaTool($this->entityManager)->createSchema($this->entityManager->getMetadataFactory()->getAllMetadata());

        return new DoctrineJournalRepository($this->entityManager);
    }

    #[Override]
    protected function clear(): void
    {
        $this->entityManager?->clear();
    }
}
