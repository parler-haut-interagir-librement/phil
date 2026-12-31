<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Infrastructure\Dbal;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\ParameterType;

/**
 * The writes the stores share: a row added or replaced, and several rows in one statement.
 *
 * @internal
 */
final readonly class Writer
{
    /** The rows one statement inserts at most. */
    private const int ROWS = 100;

    public function __construct(
        private Connection $connection,
    ) {
    }

    /**
     * @param non-empty-array<string, int|string|null> $values
     *
     * @throws Exception when the database fails
     */
    public function put(string $table, string $id, array $values): void
    {
        if (false === $this->connection->fetchOne(\sprintf('SELECT 1 FROM %s WHERE id = ?', $table), [$id])) {
            $values = ['id' => $id] + $values;
            $this->connection->insert($table, $values, self::types($values));
        } else {
            $this->connection->update($table, $values, ['id' => $id], self::types($values));
        }
    }

    /**
     * @param list<non-empty-array<string, int|string|null>> $rows each with the same columns, in the same order
     *
     * @throws Exception when the database fails
     */
    public function add(string $table, array $rows): void
    {
        foreach (array_chunk($rows, self::ROWS) as $chunk) {
            $columns = array_keys($chunk[0]);
            $values = array_merge(...array_map(array_values(...), $chunk));
            $row = '('.implode(', ', array_fill(0, \count($columns), '?')).')';

            $this->connection->executeStatement(
                \sprintf('INSERT INTO %s (%s) VALUES %s', $table, implode(', ', $columns), implode(', ', array_fill(0, \count($chunk), $row))),
                $values,
                array_values(self::types($values)),
            );
        }
    }

    /**
     * How each value is bound, by its own type: an integer never reaches a number column as a text.
     *
     * @template K of array-key
     *
     * @param array<K, int|string|null> $values
     *
     * @return array<K, ParameterType>
     */
    public static function types(array $values): array
    {
        return array_map(static fn (int|string|null $value): ParameterType => match (true) {
            null === $value => ParameterType::NULL,
            \is_int($value) => ParameterType::INTEGER,
            default => ParameterType::STRING,
        }, $values);
    }
}
