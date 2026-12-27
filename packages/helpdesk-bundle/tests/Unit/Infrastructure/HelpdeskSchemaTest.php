<?php

declare(strict_types=1);

namespace Phil\HelpdeskBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index\IndexedColumn;
use Doctrine\DBAL\Schema\Name\UnqualifiedName;
use Doctrine\DBAL\Schema\Schema;
use Phil\HelpdeskBundle\Infrastructure\Doctrine\HelpdeskTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * The columns of the tables as the schema declares them: name, type, required, length, fixed length.
 */
#[CoversClass(HelpdeskTables::class)]
final class HelpdeskSchemaTest extends TestCase
{
    public function testEachColumnHasItsTypeItsLengthAndWhetherItIsRequired(): void
    {
        self::assertSame([
            'conversation_id:string:1:36:1',
            'queue:string:1:64:0',
            'status:string:1:16:0',
            'requester:string:0:190:0',
            'assignee:string:0:190:0',
            'opened_at:datetime_utc_immutable:1::0',
            'updated_at:datetime_utc_immutable:1::0',
            'closed_at:datetime_utc_immutable:0::0',
        ], $this->columns(HelpdeskTables::TICKET));
        self::assertSame([
            'message_id:string:1:250:0',
            'conversation_id:string:1:36:1',
            'noted_at:datetime_utc_immutable:1::0',
        ], $this->columns(HelpdeskTables::MAIL));
        self::assertSame([
            'conversation_id:string:1:36:1',
            'agent:string:1:190:0',
        ], $this->columns(HelpdeskTables::AGENT));
    }

    public function testTheMailsAreFoundByIdentifierAndByRequest(): void
    {
        $table = HelpdeskTables::configure(Schema::editor()->create())->getTable(HelpdeskTables::MAIL);

        self::assertSame(['message_id'], array_map(static fn (UnqualifiedName $column): string => $column->toString(), $table->getPrimaryKeyConstraint()?->getColumnNames() ?? []));
        self::assertTrue($table->hasIndex('idx_phil_helpdesk_mail_conversation'));
        self::assertSame(['conversation_id'], array_map(static fn (IndexedColumn $column): string => $column->getColumnName()->toString(), $table->getIndex('idx_phil_helpdesk_mail_conversation')->getIndexedColumns()));
    }

    public function testTheAgentsAreNotedByRequest(): void
    {
        $table = HelpdeskTables::configure(Schema::editor()->create())->getTable(HelpdeskTables::AGENT);

        self::assertSame(['conversation_id', 'agent'], array_map(static fn (UnqualifiedName $column): string => $column->toString(), $table->getPrimaryKeyConstraint()?->getColumnNames() ?? []));
        self::assertSame(['agent'], array_map(static fn (IndexedColumn $column): string => $column->getColumnName()->toString(), $table->getIndex('idx_phil_helpdesk_agent')->getIndexedColumns()));
    }

    #[TestWith([HelpdeskTables::TICKET, 'requester'])]
    #[TestWith([HelpdeskTables::TICKET, 'assignee'])]
    #[TestWith([HelpdeskTables::AGENT, 'agent'])]
    public function testAPersonIsComparedByteByByteOnMySql(string $table, string $name): void
    {
        $column = HelpdeskTables::configure(Schema::editor()->create(), new MySQLPlatform())->getTable($table)->getColumn($name);
        self::assertSame(['utf8mb4', 'utf8mb4_bin'], [$column->getCharset(), $column->getCollation()]);

        foreach ([null, new PostgreSQLPlatform()] as $platform) {
            $column = HelpdeskTables::configure(Schema::editor()->create(), $platform)->getTable($table)->getColumn($name);
            self::assertSame([null, null], [$column->getCharset(), $column->getCollation()]);
        }
    }

    /**
     * @return list<string>
     */
    private function columns(string $table): array
    {
        return array_map(
            static fn (Column $column): string => \sprintf(
                '%s:%s:%s:%s:%s',
                $column->getObjectName()->toString(),
                $column->getTypeName(),
                $column->getNotnull() ? '1' : '0',
                $column->getLength() ?? '',
                $column->getFixed() ? '1' : '0',
            ),
            HelpdeskTables::configure(Schema::editor()->create())->getTable($table)->getColumns(),
        );
    }
}
