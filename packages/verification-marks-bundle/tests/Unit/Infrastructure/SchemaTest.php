<?php

declare(strict_types=1);

namespace Phil\VerificationMarksBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Index\IndexedColumn;
use Doctrine\DBAL\Schema\Index\IndexType;
use Doctrine\DBAL\Schema\Name\UnqualifiedName;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Phil\VerificationMarksBundle\Infrastructure\Doctrine\VerificationMarksSchemaListener;
use Phil\VerificationMarksBundle\Infrastructure\Doctrine\VerificationMarksTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(VerificationMarksTables::class)]
#[CoversClass(VerificationMarksSchemaListener::class)]
final class SchemaTest extends TestCase
{
    public function testTheMarksTheirColumnsAndTheirIndexes(): void
    {
        $table = VerificationMarksTables::configure(Schema::editor()->create())->getTable(VerificationMarksTables::MARKS);

        self::assertSame(['id'], $this->primaryKey($table));
        self::assertSame([
            'id' => [26, true],
            'subject_type' => [32, true],
            'subject_id' => [191, true],
            'kind' => [16, true],
            'claim' => [2048, true],
            'standing_key' => [64, false],
            'standing_slot' => [null, false],
            'issuer' => [191, false],
            'issued_at' => [null, true],
            'checked_at' => [null, true],
            'proof' => [2048, false],
            'revoked_at' => [null, false],
            'revoked_by' => [191, false],
            'revocation_reason' => [null, false],
        ], $this->columns($table));
        self::assertSame([
            'phil_verification_marks_standing' => [true, ['standing_key']],
            'phil_verification_marks_slot' => [true, ['subject_type', 'subject_id', 'standing_slot']],
            'phil_verification_marks_subject' => [false, ['subject_type', 'subject_id', 'issued_at']],
            'phil_verification_marks_kind' => [false, ['kind', 'revoked_at']],
            'phil_verification_marks_checked' => [false, ['kind', 'checked_at']],
            'phil_verification_marks_issuer' => [false, ['issuer']],
            'phil_verification_marks_revoked_by' => [false, ['revoked_by']],
        ], $this->indexes($table));
    }

    public function testTheChallengesOnePerSubjectAndDomain(): void
    {
        $table = VerificationMarksTables::configure(Schema::editor()->create())->getTable(VerificationMarksTables::CHALLENGES);

        self::assertSame(['subject_type', 'subject_id', 'domain'], $this->primaryKey($table));
        self::assertSame([
            'subject_type' => [32, true],
            'subject_id' => [191, true],
            'domain' => [253, true],
            'name' => [40, true],
            'token' => [32, true],
            'started_at' => [null, true],
            'expires_at' => [null, true],
        ], $this->columns($table));
        self::assertSame(['phil_verification_challenges_expires' => [false, ['expires_at']]], $this->indexes($table));
    }

    public function testTheTextComparesByteByByteOnMySql(): void
    {
        $schema = VerificationMarksTables::configure(Schema::editor()->create(), new MySQLPlatform());

        foreach ([VerificationMarksTables::MARKS => ['id', 'subject_type', 'subject_id', 'kind', 'claim', 'standing_key', 'issuer', 'proof', 'revoked_by'], VerificationMarksTables::CHALLENGES => ['subject_type', 'subject_id', 'domain', 'name', 'token']] as $name => $columns) {
            foreach ($columns as $column) {
                self::assertSame('utf8mb4_bin', $schema->getTable($name)->getColumn($column)->getCollation(), $column);
                self::assertSame('utf8mb4', $schema->getTable($name)->getColumn($column)->getCharset(), $column);
            }
        }

        self::assertNull(VerificationMarksTables::configure(Schema::editor()->create(), new PostgreSQLPlatform())->getTable(VerificationMarksTables::MARKS)->getColumn('id')->getCollation());
        self::assertNull(VerificationMarksTables::configure(Schema::editor()->create())->getTable(VerificationMarksTables::CHALLENGES)->getColumn('domain')->getCollation());
    }

    public function testTablesAlreadyThereAreKept(): void
    {
        $schema = VerificationMarksTables::configure(Schema::editor()->create());

        self::assertSame($schema, VerificationMarksTables::configure($schema));
    }

    public function testAMissingTableIsAddedBesideTheOther(): void
    {
        $marks = VerificationMarksTables::configure(Schema::editor()->create())->getTable(VerificationMarksTables::MARKS);
        $schema = VerificationMarksTables::configure(Schema::editor()->setTables($marks)->create());

        self::assertTrue($schema->hasTable(VerificationMarksTables::CHALLENGES));
        self::assertSame($marks, $schema->getTable(VerificationMarksTables::MARKS));

        $challenges = VerificationMarksTables::configure(Schema::editor()->create())->getTable(VerificationMarksTables::CHALLENGES);

        self::assertTrue(VerificationMarksTables::configure(Schema::editor()->setTables($challenges)->create())->hasTable(VerificationMarksTables::MARKS));
    }

    public function testTheTablesJoinTheSchemaOfTheirConnection(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $event = new GenerateSchemaEventArgs($this->entityManager($connection), $connection->createSchemaManager()->introspectSchema());

        new VerificationMarksSchemaListener($connection)->postGenerateSchema($event);

        self::assertTrue($event->getSchema()->hasTable(VerificationMarksTables::MARKS));
        self::assertTrue($event->getSchema()->hasTable(VerificationMarksTables::CHALLENGES));
    }

    public function testTheSchemaOfAnotherConnectionIsLeftAlone(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $other = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $event = new GenerateSchemaEventArgs($this->entityManager($other), $other->createSchemaManager()->introspectSchema());

        new VerificationMarksSchemaListener($connection)->postGenerateSchema($event);

        self::assertSame([], $event->getSchema()->getTables());
    }

    /**
     * @return list<string>
     */
    private function primaryKey(Table $table): array
    {
        $key = $table->getPrimaryKeyConstraint();

        return $key instanceof PrimaryKeyConstraint ? array_map(static fn (UnqualifiedName $name): string => $name->toString(), $key->getColumnNames()) : [];
    }

    /**
     * @return array<string, array{?int, bool}>
     */
    private function columns(Table $table): array
    {
        $columns = [];

        foreach ($table->getColumns() as $column) {
            $columns[$column->getObjectName()->toString()] = [$column->getLength(), $column->getNotnull()];
        }

        return $columns;
    }

    /**
     * @return array<string, array{bool, list<string>}>
     */
    private function indexes(Table $table): array
    {
        $indexes = [];

        foreach ($table->getIndexes() as $index) {
            if ('primary' !== strtolower($index->getObjectName()->toString())) {
                $indexes[$index->getObjectName()->toString()] = [IndexType::UNIQUE === $index->getType(), array_map(static fn (IndexedColumn $column): string => $column->getColumnName()->toString(), $index->getIndexedColumns())];
            }
        }

        return $indexes;
    }

    private function entityManager(Connection $connection): EntityManager
    {
        $configuration = ORMSetup::createAttributeMetadataConfig([], true);
        $configuration->enableNativeLazyObjects(true);

        return new EntityManager($connection, $configuration);
    }
}
