<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Index\IndexedColumn;
use Doctrine\DBAL\Schema\Index\IndexType;
use Doctrine\DBAL\Schema\Name\UnqualifiedName;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Phil\ElectionsBundle\Infrastructure\Doctrine\ElectionSchemaListener;
use Phil\ElectionsBundle\Infrastructure\Doctrine\ElectionTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ElectionTables::class)]
#[CoversClass(ElectionSchemaListener::class)]
final class ElectionTablesTest extends TestCase
{
    public function testTheTablesTheirKeysAndTheirIndexes(): void
    {
        $schema = ElectionTables::configure(Schema::editor()->create());

        self::assertSame(['phil_elections_elections', 'phil_elections_candidacies', 'phil_elections_decisions'], ElectionTables::ALL);

        $elections = $schema->getTable(ElectionTables::ELECTIONS);
        $candidacies = $schema->getTable(ElectionTables::CANDIDACIES);
        $decisions = $schema->getTable(ElectionTables::DECISIONS);

        self::assertSame(['id'], $this->primary($elections));
        self::assertSame(['id'], $this->primary($candidacies));
        self::assertSame(['scope', 'created_at'], $this->columns($elections, 'phil_elections_elections_scope'));
        self::assertSame(['next_phase_at'], $this->columns($elections, 'phil_elections_elections_due'));
        self::assertSame(['created_by'], $this->columns($elections, 'phil_elections_elections_author'));
        self::assertSame(['election_id', 'created_at'], $this->columns($candidacies, 'phil_elections_candidacies_election'));
        self::assertSame(['member'], $this->columns($candidacies, 'phil_elections_candidacies_member'));
        self::assertSame($candidacies->getIndex('phil_elections_candidacies_stands')->getType(), IndexType::UNIQUE);
        self::assertSame(['election_id', 'member'], $this->columns($candidacies, 'phil_elections_candidacies_stands'));
        self::assertNotSame($elections->getIndex('phil_elections_elections_due')->getType(), IndexType::UNIQUE);
        self::assertSame('datetime_utc_immutable', $elections->getColumn('next_phase_at')->getTypeName());
        self::assertSame('boolean', $elections->getColumn('anonymous')->getTypeName());
        self::assertSame('text', $candidacies->getColumn('answers')->getTypeName());
        self::assertSame('integer', $elections->getColumn('revision')->getTypeName());
        self::assertFalse($elections->getColumn('next_phase_at')->getNotnull());
        self::assertTrue($elections->getColumn('created_at')->getNotnull());
        self::assertFalse($elections->getColumn('description')->getNotnull());
        self::assertTrue($elections->getColumn('questions')->getNotnull());
        self::assertFalse($elections->getColumn('poll_id')->getNotnull());
        self::assertTrue($elections->getColumn('scope')->getNotnull());
        self::assertSame(191, $elections->getColumn('scope')->getLength());
        self::assertSame(150, $elections->getColumn('title')->getLength());
        self::assertSame(100, $candidacies->getColumn('name')->getLength());
        self::assertSame(26, $elections->getColumn('id')->getLength());
        self::assertSame(16, $elections->getColumn('phase')->getLength());
        self::assertSame(36, $elections->getColumn('poll_id')->getLength());
        self::assertSame(26, $candidacies->getColumn('id')->getLength());
        self::assertSame(26, $candidacies->getColumn('election_id')->getLength());
        self::assertSame(16, $candidacies->getColumn('state')->getLength());
        self::assertNull($elections->getColumn('scope')->getCollation());
        self::assertSame(['election_id', 'revision', 'line'], $this->primary($decisions));
        self::assertSame(26, $decisions->getColumn('election_id')->getLength());
        self::assertTrue($elections->getColumn('seats')->getNotnull());
        self::assertSame(['actor'], $this->columns($decisions, 'phil_elections_decisions_actor'));
        self::assertFalse($decisions->getColumn('actor')->getNotnull());
        self::assertFalse($decisions->getColumn('candidacy_id')->getNotnull());
        self::assertFalse($decisions->getColumn('note')->getNotnull());
        self::assertTrue($decisions->getColumn('kind')->getNotnull());
        self::assertSame(32, $decisions->getColumn('kind')->getLength());
        self::assertSame(16, $decisions->getColumn('role')->getLength());
        self::assertSame(191, $decisions->getColumn('actor')->getLength());
        self::assertSame(26, $decisions->getColumn('candidacy_id')->getLength());
        self::assertSame('integer', $decisions->getColumn('line')->getTypeName());
        self::assertTrue($decisions->getColumn('line')->getNotnull());
        self::assertSame('datetime_utc_immutable', $decisions->getColumn('decided_at')->getTypeName());
        self::assertFalse($elections->getColumn('primary_poll_id')->getNotnull());
        self::assertSame(36, $elections->getColumn('primary_poll_id')->getLength());
        self::assertTrue($elections->getColumn('primary_skipped')->getNotnull());
        self::assertFalse($elections->getColumn('primary_opens_at')->getNotnull());
        self::assertFalse($elections->getColumn('finalists')->getNotnull());
        self::assertSame('integer', $elections->getColumn('finalists')->getTypeName());
    }

    public function testKeysCompareByteByByteOnMySql(): void
    {
        $schema = ElectionTables::configure(Schema::editor()->create(), new MySQLPlatform());
        $elections = $schema->getTable(ElectionTables::ELECTIONS);
        $candidacies = $schema->getTable(ElectionTables::CANDIDACIES);

        self::assertSame('utf8mb4_bin', $elections->getColumn('scope')->getCollation());
        self::assertSame('utf8mb4', $elections->getColumn('scope')->getCharset());
        self::assertSame('utf8mb4_bin', $candidacies->getColumn('member')->getCollation());
        self::assertSame('utf8mb4_bin', $schema->getTable(ElectionTables::DECISIONS)->getColumn('actor')->getCollation());
        self::assertSame('utf8mb4_bin', $elections->getColumn('primary_poll_id')->getCollation());
        self::assertNull($elections->getColumn('title')->getCollation());
        self::assertNull($candidacies->getColumn('name')->getCollation());
        self::assertNull(ElectionTables::configure(Schema::editor()->create(), new PostgreSQLPlatform())->getTable(ElectionTables::ELECTIONS)->getColumn('scope')->getCollation());
    }

    public function testATableThereAlreadyIsKept(): void
    {
        $kept = Table::editor()->setUnquotedName(ElectionTables::ELECTIONS)->setColumns(...ElectionTables::configure(Schema::editor()->create())->getTable(ElectionTables::CANDIDACIES)->getColumns())->create();
        $schema = ElectionTables::configure(Schema::editor()->addTable($kept)->create());

        self::assertTrue($schema->getTable(ElectionTables::ELECTIONS)->hasColumn('member'));
        self::assertTrue($schema->hasTable(ElectionTables::CANDIDACIES));
    }

    public function testTheListenerAddsTheTablesToTheSchemaOfItsConnectionOnly(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $listener = new ElectionSchemaListener($connection);
        $manager = self::createStub(EntityManagerInterface::class);
        $manager->method('getConnection')->willReturn($connection);
        $event = new GenerateSchemaEventArgs($manager, Schema::editor()->create());
        $listener->postGenerateSchema($event);

        self::assertTrue($event->getSchema()->hasTable(ElectionTables::ELECTIONS));
        self::assertTrue($event->getSchema()->hasTable(ElectionTables::CANDIDACIES));

        $elsewhere = self::createStub(EntityManagerInterface::class);
        $elsewhere->method('getConnection')->willReturn(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]));
        $untouched = new GenerateSchemaEventArgs($elsewhere, Schema::editor()->create());
        $listener->postGenerateSchema($untouched);

        self::assertFalse($untouched->getSchema()->hasTable(ElectionTables::ELECTIONS));
    }

    /**
     * @return list<string>
     */
    private function columns(Table $table, string $index): array
    {
        return array_map(static fn (IndexedColumn $column): string => $column->getColumnName()->toString(), $table->getIndex($index)->getIndexedColumns());
    }

    /**
     * @return list<string>
     */
    private function primary(Table $table): array
    {
        $key = $table->getPrimaryKeyConstraint();
        self::assertNotNull($key);

        return array_map(static fn (UnqualifiedName $name): string => $name->toString(), $key->getColumnNames());
    }
}
