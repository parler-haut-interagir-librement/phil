<?php

declare(strict_types=1);

namespace Phil\ConventionBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Index\IndexedColumn;
use Doctrine\DBAL\Schema\Name\UnqualifiedName;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Phil\ConventionBundle\Infrastructure\Doctrine\ProgrammeTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProgrammeTables::class)]
final class ProgrammeTablesTest extends TestCase
{
    public function testTheColumns(): void
    {
        $schema = ProgrammeTables::configure(Schema::editor()->create());
        $columns = [];

        foreach (ProgrammeTables::ALL as $name) {
            foreach ($schema->getTable($name)->getColumns() as $column) {
                $columns[$name][$column->getObjectName()->toString()] = $this->describe($column);
            }
        }

        self::assertSame([
            ProgrammeTables::ROOMS => [
                'id' => 'string(36)',
                'name' => 'string(200)',
                'table_count' => 'integer',
                'venue' => 'string(36) null',
            ],
            ProgrammeTables::SLOTS => [
                'id' => 'string(36)',
                'name' => 'string(200)',
                'starts_at' => 'bigint',
                'ends_at' => 'bigint',
                'timezone' => 'string(64)',
            ],
            ProgrammeTables::SESSIONS => [
                'id' => 'string(36)',
                'title' => 'string(200)',
                'slot_id' => 'string(36)',
                'room_id' => 'string(36)',
                'table_count' => 'integer',
                'min_seats' => 'integer',
                'max_seats' => 'integer',
                'language' => 'string(35) null',
                'calendar_event' => 'string(36) null',
                'fee_minor_units' => 'integer null',
                'fee_currency' => 'string(3) null',
                'source' => 'string(100) null',
            ],
            ProgrammeTables::SIGN_UPS => [
                'id' => 'string(36)',
                'session_id' => 'string(36)',
                'person' => 'string(190)',
                'role' => 'string(16)',
                'table_number' => 'integer null',
                'asked_table' => 'integer null',
                'signed_at' => 'bigint',
                'paid_order' => 'string(64) null',
            ],
            ProgrammeTables::REFUNDS => [
                'id' => 'string(36)',
                'paid_order' => 'string(64)',
            ],
        ], $columns);
    }

    public function testTheIndexes(): void
    {
        $schema = ProgrammeTables::configure(Schema::editor()->create());
        $indexes = [];

        foreach (ProgrammeTables::ALL as $name) {
            $table = $schema->getTable($name);
            self::assertSame(['id'], array_map(static fn (UnqualifiedName $column): string => $column->toString(), $table->getPrimaryKeyConstraint()?->getColumnNames() ?? []));

            foreach ($table->getIndexes() as $index) {
                $indexes[$index->getObjectName()->toString()] = $this->columns($index);
            }
        }

        ksort($indexes);

        self::assertSame([
            'phil_convention_sessions_room_id' => ['room_id'],
            'phil_convention_sessions_slot_id' => ['slot_id'],
            'phil_convention_sessions_source' => ['source'],
            'phil_convention_sign_ups_paid_order' => ['paid_order'],
            'phil_convention_sign_ups_person' => ['person'],
            'phil_convention_sign_ups_session_id' => ['session_id'],
            // The primary key of every table, under the one name DBAL gives it.
            'primary' => ['id'],
        ], $indexes);
    }

    private function describe(Column $column): string
    {
        $type = Types::STRING === $column->getTypeName() ? \sprintf('string(%d)', $column->getLength() ?? 0) : $column->getTypeName();

        return $type.($column->getNotnull() ? '' : ' null');
    }

    /**
     * @return list<string>
     */
    private function columns(Index $index): array
    {
        return array_map(static fn (IndexedColumn $column): string => $column->getColumnName()->toString(), $index->getIndexedColumns());
    }
}
