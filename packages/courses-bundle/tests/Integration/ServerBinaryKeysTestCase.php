<?php

declare(strict_types=1);

namespace Phil\CoursesBundle\Tests\Integration;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Override;
use Phil\CoursesBundle\Domain\Catalogue\CatalogueAudience;
use Phil\CoursesBundle\Domain\Exception\InvalidCourse;
use Phil\CoursesBundle\Domain\Model\Assignment;
use Phil\CoursesBundle\Domain\Model\Catalogue;
use Phil\CoursesBundle\Domain\Model\Course;
use Phil\CoursesBundle\Domain\Training\AssigneeKind;
use Phil\CoursesBundle\Domain\ValueObject\LearnerId;
use Phil\CoursesBundle\Infrastructure\Doctrine\CourseTables;
use Phil\CoursesBundle\Infrastructure\Doctrine\SchemaListener;
use Phil\CoursesBundle\Infrastructure\Privacy\Cmi5Privacy;
use Phil\CoursesBundle\Infrastructure\Privacy\PathsPrivacy;
use Phil\CoursesBundle\Infrastructure\Privacy\ScormPrivacy;
use Phil\CoursesBundle\Infrastructure\Privacy\TrainingPrivacy;
use Phil\CoursesBundle\Tests\Unit\Fixture\Store;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * Identifiers that differ by case, accents or a final space, on a real server, in the tables of the version before —
 * which set no collation — once migrated.
 */
abstract class ServerBinaryKeysTestCase extends TestCase
{
    private const string AU = 'https://example.org/au';

    protected ?Connection $connection = null;

    /**
     * The variable of the server's URL.
     */
    abstract protected function variable(): string;

    #[Override]
    protected function tearDown(): void
    {
        if ($this->connection instanceof Connection) {
            Store::drop($this->connection);
            $this->connection->close();
            $this->connection = null;
        }
    }

    public function testALearnerNeverTakesTheRecordsOfAnotherWhoDiffersByCase(): void
    {
        $store = $this->migrated();
        $course = $store->courses->create('Knots');
        $path = $store->paths->create('Rigging');
        $store->paths->addStep($path->id, $course->id);
        $ann = LearnerId::of('Ann');
        $other = LearnerId::of('ann');
        $enrolled = $store->enrollments->enroll($course->id, $ann);
        $inPath = $store->paths->enroll($path->id, $ann);

        self::assertNull($store->enrollments->of($course->id, $other));
        self::assertNull($store->paths->of($path->id, $other));
        self::assertNotSame($enrolled->id->value, $store->enrollments->enroll($course->id, $other)->id->value);
        self::assertNotSame($inPath->id->value, $store->paths->enroll($path->id, $other)->id->value);
    }

    public function testTheExportAndTheErasureOfALearnerLeaveAnotherWhoDiffersByCase(): void
    {
        $store = $this->migrated();
        $this->records($store, $this->course($store), 'Ann');
        $privacy = $this->privacy($store);
        $before = $this->exports($privacy, 'Ann');

        foreach ($before as $module => $records) {
            self::assertNotSame([], $records, $module);
        }

        self::assertSame(array_fill_keys(array_keys($before), []), $this->exports($privacy, 'ann'));

        foreach ($privacy as $module) {
            $module->erase(DataSubject::fromString('ann'));
        }

        self::assertSame($before, $this->exports($privacy, 'Ann'));
        self::assertCount(1, $store->assignmentStore->to(AssigneeKind::Learner, 'Ann'));
        self::assertSame('Ann', $store->assignmentStore->to(AssigneeKind::Learner, 'Bob')[0]->assignedBy?->value);
    }

    #[TestWith(['sales'])]
    #[TestWith(['Sales '])]
    public function testACatalogueIsShownToItsOwnUnitOnly(string $unit): void
    {
        $store = $this->migrated();
        $store->catalogues->create('Prices', '', CatalogueAudience::Unit, 'Sales');

        self::assertSame([], $store->catalogueStore->shownTo([$unit]));
        self::assertSame(['Prices'], array_map(static fn (Catalogue $catalogue): string => $catalogue->title, $store->catalogueStore->shownTo([$unit, 'Sales'])));
    }

    #[TestWith(['ann'])]
    #[TestWith(['Ann '])]
    public function testTheAssignmentsOfAnotherAssigneeAreNotRead(string $assignee): void
    {
        $store = $this->migrated();
        $store->assignments->assign($this->course($store)->id, AssigneeKind::Learner, 'Ann', new DateTimeImmutable('2026-12-01 UTC'));

        self::assertSame([], $store->assignmentStore->to(AssigneeKind::Learner, $assignee));
        self::assertSame(['Ann'], array_map(static fn (Assignment $assignment): string => $assignment->assignee, $store->assignmentStore->to(AssigneeKind::Learner, 'Ann')));
    }

    #[TestWith(['bookmark'])]
    #[TestWith(['Bookmárk'])]
    public function testAStateDocumentNeverReplacesAnother(string $stateId): void
    {
        $store = $this->migrated();
        $store->lrs->saveState(self::AU, 'r1', 'Bookmark', '{"page":1}');

        self::assertNull($store->lrs->state(self::AU, 'r1', $stateId));
        $store->lrs->deleteState(self::AU, 'r1', $stateId);
        $store->lrs->saveState(self::AU, 'r1', $stateId, '{"page":2}');

        self::assertSame('{"page":1}', $store->lrs->state(self::AU, 'r1', 'Bookmark'));
        self::assertSame('{"page":2}', $store->lrs->state(self::AU, 'r1', $stateId));
    }

    public function testAStateDocumentThatDiffersByAFinalSpaceNeverReplacesAnother(): void
    {
        $store = $this->migrated();
        $store->lrs->saveState(self::AU, 'r1', 'bookmark', '{"page":1}');

        self::assertNull($store->lrs->state(self::AU, 'r1', 'bookmark '));
        $store->lrs->deleteState(self::AU, 'r1', 'bookmark ');

        try {
            $store->lrs->saveState(self::AU, 'r1', 'bookmark ', '{"page":2}');
            self::assertNotInstanceOf(AbstractMySQLPlatform::class, $store->connection->getDatabasePlatform());
            self::assertSame('{"page":2}', $store->lrs->state(self::AU, 'r1', 'bookmark '));
        } catch (InvalidCourse) {
            // utf8mb4_bin holds one of the two: the second is refused.
            self::assertInstanceOf(AbstractMySQLPlatform::class, $store->connection->getDatabasePlatform());
        }

        self::assertSame('{"page":1}', $store->lrs->state(self::AU, 'r1', 'bookmark'));
    }

    /**
     * @param 'diff'|'upgrade' $by
     */
    #[TestWith(['diff'])]
    #[TestWith(['upgrade'])]
    public function testTheTablesOfTheVersionBeforeAreMigratedWithEveryRow(string $by): void
    {
        $store = new Store($this->versionBefore());
        $course = $this->course($store);
        $this->records($store, $course, 'Ann');
        $this->records($store, $course, 'Eve');
        $store->catalogues->create('Prices', '', CatalogueAudience::Unit, 'Sales');
        $rows = $this->rows($store->connection);
        self::assertNotContains([], array_intersect_key($rows, array_flip([CourseTables::ENROLLMENT, CourseTables::STATE, CourseTables::ASSIGNMENT, CourseTables::OBLIGATION, CourseTables::TRANSCRIPT, CourseTables::PATH_ENROLLMENT, CourseTables::CATALOGUE])));

        'diff' === $by ? $this->diff($store->connection) : $this->upgrade($store->connection);

        self::assertSame($rows, $this->rows($store->connection));
        self::assertSame([], CourseTables::upgrade($store->connection));
        self::assertSame([], $this->pending($store->connection));
    }

    protected function migrated(): Store
    {
        $connection = $this->versionBefore();
        $this->diff($connection);

        return new Store($connection);
    }

    private function course(Store $store): Course
    {
        $course = $store->courses->create('Knots');
        $module = $store->courses->addModule($course->id, 'Basics');
        $store->courses->addActivity($module->id, 'SCO', 'scorm', ['path' => 'a.html', 'scorm_version' => 'scorm2004']);

        return $course;
    }

    /**
     * What the four privacy modules know of a learner: an obligation and a transcript, an enrollment in a path, a
     * state document and a SCORM attempt; and an assignment they made to Bob.
     */
    private function records(Store $store, Course $course, string $name): void
    {
        $learner = LearnerId::of($name);
        $due = new DateTimeImmutable('2026-12-01 UTC');
        $store->assignments->assign($course->id, AssigneeKind::Learner, $learner->value, $due);
        $store->assignments->assign($course->id, AssigneeKind::Learner, 'Bob', $due, by: $learner);

        $path = $store->paths->create('Rigging');
        $store->paths->addStep($path->id, $course->id);
        $store->paths->enroll($path->id, $learner);

        $enrollment = $store->enrollments->enroll($course->id, $learner);
        $store->lrs->saveState(self::AU, $enrollment->registration, 'bookmark', '{"page":1}');
        $store->scorm->launch($store->courses->outline($course->id)->activities()[0], $enrollment);
        $store->transcripts->record($enrollment, new DateTimeImmutable('2026-11-13 UTC'));
    }

    /**
     * @return array<string, PersonalDataExporter&PersonalDataEraser>
     */
    private function privacy(Store $store): array
    {
        return [
            'training' => new TrainingPrivacy($store->assignmentStore, $store->transcriptStore),
            'paths' => new PathsPrivacy($store->pathStore),
            'cmi5' => new Cmi5Privacy($store->enrollmentStore, $store->sessionStore, $store->lrs, $store->lrs),
            'scorm' => new ScormPrivacy($store->enrollmentStore, $store->attemptStore),
        ];
    }

    /**
     * @param array<string, PersonalDataExporter&PersonalDataEraser> $privacy
     *
     * @return array<string, array<array-key, mixed>>
     */
    private function exports(array $privacy, string $person): array
    {
        return array_map(static fn (PersonalDataExporter $module): array => $module->export(DataSubject::fromString($person)), $privacy);
    }

    /**
     * @return array<string, list<array<string, mixed>>> the rows of each table, in an order no collation changes
     */
    private function rows(Connection $connection): array
    {
        $rows = [];

        foreach (CourseTables::ALL as $table) {
            $rows[$table] = $connection->fetchAllAssociative('SELECT * FROM '.$table);
            usort($rows[$table], static fn (array $one, array $other): int => serialize($one) <=> serialize($other));
        }

        return $rows;
    }

    /**
     * Brings the tables to those the listener declares, as `doctrine:migrations:diff` then `migrate` do.
     */
    private function diff(Connection $connection): void
    {
        foreach ($this->pending($connection) as $sql) {
            $connection->executeStatement($sql);
        }
    }

    /**
     * @return list<string>
     */
    private function pending(Connection $connection): array
    {
        $entityManager = self::createStub(EntityManagerInterface::class);
        $entityManager->method('getConnection')->willReturn($connection);
        $event = new GenerateSchemaEventArgs($entityManager, Schema::editor()->create());
        new SchemaListener($connection)->postGenerateSchema($event);
        $manager = $connection->createSchemaManager();
        $pending = [];

        foreach ($event->getSchema()->getTables() as $table) {
            $current = $manager->introspectTableByUnquotedName($table->getObjectName()->getUnqualifiedName()->getValue());
            array_push($pending, ...$connection->getDatabasePlatform()->getAlterTableSQL($manager->createComparator()->compareTables($current, $table)));
        }

        return $pending;
    }

    private function upgrade(Connection $connection): void
    {
        foreach (CourseTables::upgrade($connection) as $sql) {
            $connection->executeStatement($sql);
        }
    }

    /**
     * The tables without a platform, thus in the collation of the server, as the version before declared these columns.
     */
    private function versionBefore(): Connection
    {
        $url = getenv($this->variable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server.', $this->variable()));
        }

        $this->connection = DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
        Store::drop($this->connection);

        foreach (CourseTables::configure(Schema::editor()->create())->toSql($this->connection->getDatabasePlatform()) as $sql) {
            $this->connection->executeStatement($sql);
        }

        return $this->connection;
    }
}
