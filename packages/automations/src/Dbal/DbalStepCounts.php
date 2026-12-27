<?php

declare(strict_types=1);

namespace Phil\Automations\Dbal;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Override;
use Phil\Automations\Contract\StepCounts;
use Phil\Automations\Definition\AutomationId;
use Phil\Automations\Run\StepCount;
use Phil\Automations\Run\StepOutcome;

/**
 * The counts in one table of a Doctrine DBAL connection, a row for each step of each version. The server itself adds
 * one to a number, so that workers counting the same step at the same time lose nothing.
 */
final readonly class DbalStepCounts implements StepCounts
{
    public const string TABLE = 'phil_automation_step_count';

    private const array KEY = ['automation_id', 'version', 'step_id'];

    private const array KEY_TYPES = [ParameterType::STRING, ParameterType::INTEGER, ParameterType::STRING];

    /** @var non-empty-string */
    private string $table;

    public function __construct(
        private Connection $connection,
        string $table = self::TABLE,
    ) {
        $this->table = Sql::tableName($table);
    }

    /**
     * Adds the table to a schema that lacks it: one a migration builds, or the one the ORM generates.
     */
    public function configureSchema(Schema $schema): Schema
    {
        if ($schema->hasTable($this->table)) {
            return $schema;
        }

        return $schema->edit()->addTable($this->tableDefinition())->create();
    }

    #[Override]
    public function add(AutomationId $automation, int $version, string $stepId, StepOutcome $outcome): void
    {
        $key = [$automation->value, $version, $stepId];

        if ($this->increment($key, $outcome)) {
            return;
        }

        // The first run to leave the step: another worker may insert the row first, and both then add to it.
        $this->connection->executeStatement(
            Sql::insertUnlessPresent($this->connection->getDatabasePlatform(), $this->table, [...self::KEY, 'passed', 'filtered', 'failed'], self::KEY),
            [...$key, 0, 0, 0],
            [...self::KEY_TYPES, ParameterType::INTEGER, ParameterType::INTEGER, ParameterType::INTEGER],
        );
        $this->increment($key, $outcome);
    }

    #[Override]
    public function of(AutomationId $automation, int $version): array
    {
        $rows = $this->connection->fetchAllAssociative(
            \sprintf('SELECT step_id, passed, filtered, failed FROM %s WHERE automation_id = ? AND version = ?', $this->table),
            [$automation->value, $version],
            [ParameterType::STRING, ParameterType::INTEGER],
        );

        return array_map(static fn (array $row): StepCount => new StepCount(
            Sql::string($row['step_id']),
            Sql::integer($row['passed']),
            Sql::integer($row['filtered']),
            Sql::integer($row['failed']),
        ), $rows);
    }

    /**
     * @param array{string, int, string} $key
     *
     * @return bool `false` when the step has no row yet
     */
    private function increment(array $key, StepOutcome $outcome): bool
    {
        return 1 === (int) $this->connection->executeStatement(
            \sprintf('UPDATE %1$s SET %2$s = %2$s + 1 WHERE automation_id = ? AND version = ? AND step_id = ?', $this->table, $outcome->value),
            $key,
            self::KEY_TYPES,
        );
    }

    private function tableDefinition(): Table
    {
        return Table::editor()
            ->setUnquotedName($this->table)
            ->setColumns(
                Column::editor()->setUnquotedName('automation_id')->setTypeName(Types::STRING)->setLength(64)->create(),
                Column::editor()->setUnquotedName('version')->setTypeName(Types::INTEGER)->create(),
                Column::editor()->setUnquotedName('step_id')->setTypeName(Types::STRING)->setLength(64)->create(),
                Column::editor()->setUnquotedName('passed')->setTypeName(Types::BIGINT)->create(),
                Column::editor()->setUnquotedName('filtered')->setTypeName(Types::BIGINT)->create(),
                Column::editor()->setUnquotedName('failed')->setTypeName(Types::BIGINT)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames(...self::KEY)->create())
            ->create();
    }
}
