<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Tests\Unit\Infrastructure;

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
use Phil\TasksBundle\Infrastructure\Doctrine\TaskSchemaListener;
use Phil\TasksBundle\Infrastructure\Doctrine\TaskTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TaskTables::class)]
#[CoversClass(TaskSchemaListener::class)]
final class TaskTablesTest extends TestCase
{
    public function testTheTablesTheirKeysAndTheirIndexes(): void
    {
        $schema = TaskTables::configure(Schema::editor()->create());

        self::assertSame(['phil_tasks_boards', 'phil_tasks_tasks', 'phil_tasks_assignees', 'phil_tasks_links'], TaskTables::ALL);

        $boards = $schema->getTable(TaskTables::BOARDS);
        $tasks = $schema->getTable(TaskTables::TASKS);
        $assignees = $schema->getTable(TaskTables::ASSIGNEES);
        $links = $schema->getTable(TaskTables::LINKS);

        self::assertSame(['id'], $this->primary($boards));
        self::assertSame(['id'], $this->primary($tasks));
        self::assertSame(['task_id', 'member'], $this->primary($assignees));
        self::assertSame(['task_id', 'target_type', 'target_id'], $this->primary($links));
        self::assertSame(['team', 'name_key'], $this->columns($boards, 'phil_tasks_boards_team'));
        self::assertSame(['created_by'], $this->columns($boards, 'phil_tasks_boards_author'));
        self::assertSame(['board_id', 'column_id', 'position'], $this->columns($tasks, 'phil_tasks_tasks_column'));
        self::assertSame(['board_id', 'due_at'], $this->columns($tasks, 'phil_tasks_tasks_due'));
        self::assertSame(['created_by'], $this->columns($tasks, 'phil_tasks_tasks_author'));
        self::assertSame(['member', 'task_id'], $this->columns($assignees, 'phil_tasks_assignees_member'));
        self::assertSame(['target_type', 'target_id', 'task_id'], $this->columns($links, 'phil_tasks_links_target'));
        self::assertNotSame(IndexType::UNIQUE, $tasks->getIndex('phil_tasks_tasks_column')->getType());
        self::assertSame('datetime_utc_immutable', $tasks->getColumn('due_at')->getTypeName());
        self::assertSame('datetime_utc_immutable', $boards->getColumn('created_at')->getTypeName());
        self::assertSame('text', $tasks->getColumn('assignees')->getTypeName());
        self::assertSame('text', $boards->getColumn('columns')->getTypeName());
        self::assertSame('integer', $tasks->getColumn('position')->getTypeName());
        self::assertSame('integer', $boards->getColumn('revision')->getTypeName());
        self::assertSame('string', $tasks->getColumn('rule')->getTypeName());
        self::assertFalse($tasks->getColumn('due_at')->getNotnull());
        self::assertFalse($tasks->getColumn('rule')->getNotnull());
        self::assertFalse($tasks->getColumn('created_by')->getNotnull());
        self::assertFalse($boards->getColumn('archived_at')->getNotnull());
        self::assertTrue($tasks->getColumn('created_at')->getNotnull());
        self::assertTrue($tasks->getColumn('description')->getNotnull());
        self::assertTrue($tasks->getColumn('title')->getNotnull());
        self::assertTrue($boards->getColumn('team')->getNotnull());
        self::assertSame(191, $boards->getColumn('team')->getLength());
        self::assertSame(100, $boards->getColumn('name')->getLength());
        self::assertSame(100, $boards->getColumn('name_key')->getLength());
        self::assertSame(64, $boards->getColumn('timezone')->getLength());
        self::assertSame(191, $boards->getColumn('created_by')->getLength());
        self::assertSame(26, $boards->getColumn('id')->getLength());
        self::assertSame(26, $tasks->getColumn('id')->getLength());
        self::assertSame(26, $assignees->getColumn('task_id')->getLength());
        self::assertSame(26, $links->getColumn('task_id')->getLength());
        self::assertSame(26, $tasks->getColumn('board_id')->getLength());
        self::assertSame(26, $tasks->getColumn('column_id')->getLength());
        self::assertSame(200, $tasks->getColumn('title')->getLength());
        self::assertSame(255, $tasks->getColumn('rule')->getLength());
        self::assertSame(191, $assignees->getColumn('member')->getLength());
        self::assertSame(64, $links->getColumn('target_type')->getLength());
        self::assertSame(191, $links->getColumn('target_id')->getLength());
        self::assertNull($boards->getColumn('team')->getCollation());
    }

    public function testKeysCompareByteByByteOnMySql(): void
    {
        $schema = TaskTables::configure(Schema::editor()->create(), new MySQLPlatform());

        self::assertSame('utf8mb4_bin', $schema->getTable(TaskTables::BOARDS)->getColumn('team')->getCollation());
        self::assertSame('utf8mb4', $schema->getTable(TaskTables::BOARDS)->getColumn('team')->getCharset());
        self::assertSame('utf8mb4_bin', $schema->getTable(TaskTables::ASSIGNEES)->getColumn('member')->getCollation());
        self::assertSame('utf8mb4_bin', $schema->getTable(TaskTables::LINKS)->getColumn('target_id')->getCollation());
        self::assertSame('utf8mb4_bin', $schema->getTable(TaskTables::TASKS)->getColumn('created_by')->getCollation());
        self::assertNull($schema->getTable(TaskTables::BOARDS)->getColumn('name')->getCollation());
        self::assertNull($schema->getTable(TaskTables::TASKS)->getColumn('title')->getCollation());
        self::assertNull(TaskTables::configure(Schema::editor()->create(), new PostgreSQLPlatform())->getTable(TaskTables::BOARDS)->getColumn('team')->getCollation());
    }

    public function testATableThereAlreadyIsKept(): void
    {
        $kept = Table::editor()->setUnquotedName(TaskTables::BOARDS)->setColumns(...TaskTables::configure(Schema::editor()->create())->getTable(TaskTables::ASSIGNEES)->getColumns())->create();
        $schema = TaskTables::configure(Schema::editor()->addTable($kept)->create());

        self::assertTrue($schema->getTable(TaskTables::BOARDS)->hasColumn('member'));
        self::assertTrue($schema->hasTable(TaskTables::TASKS));
        self::assertTrue($schema->hasTable(TaskTables::LINKS));
    }

    public function testTheListenerAddsTheTablesToTheSchemaOfItsConnectionOnly(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $listener = new TaskSchemaListener($connection);
        $manager = self::createStub(EntityManagerInterface::class);
        $manager->method('getConnection')->willReturn($connection);
        $event = new GenerateSchemaEventArgs($manager, Schema::editor()->create());
        $listener->postGenerateSchema($event);

        foreach (TaskTables::ALL as $table) {
            self::assertTrue($event->getSchema()->hasTable($table));
        }

        $elsewhere = self::createStub(EntityManagerInterface::class);
        $elsewhere->method('getConnection')->willReturn(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]));
        $untouched = new GenerateSchemaEventArgs($elsewhere, Schema::editor()->create());
        $listener->postGenerateSchema($untouched);

        self::assertFalse($untouched->getSchema()->hasTable(TaskTables::BOARDS));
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
