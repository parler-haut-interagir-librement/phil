<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use UnexpectedValueException;

/**
 * What the stores of the bundle share: a row written whether it exists or not, and the reading of its columns, whose
 * types the drivers do not agree on. Dates are kept in UTC, since a DATETIME column keeps no time zone.
 */
final readonly class Rows
{
    private const string FORMAT = 'Y-m-d H:i:s';

    public function __construct(
        private Connection $connection,
    ) {
    }

    /**
     * Updates the row of the key, or inserts it; a row another process inserts meanwhile is updated.
     *
     * @param array<string, string>          $key
     * @param array<string, string|int|null> $columns
     */
    public function save(string $table, array $key, array $columns): void
    {
        if ($this->exists($table, $key) || !$this->insert($table, [...$key, ...$columns])) {
            $this->connection->update($table, $columns, $key);
        }
    }

    /**
     * The insertion runs in a transaction of its own, a savepoint inside another, since PostgreSQL refuses every
     * statement of a transaction after one that failed.
     *
     * @param array<string, string|int|null> $row
     *
     * @return bool false when a row of the same key exists
     */
    public function insert(string $table, array $row): bool
    {
        try {
            $this->connection->transactional(static function (Connection $connection) use ($table, $row): void {
                $connection->insert($table, $row);
            });
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    /**
     * @param array<string, string> $key
     */
    public function exists(string $table, array $key): bool
    {
        $where = implode(' AND ', array_map(static fn (string $column): string => $column.' = ?', array_keys($key)));

        return false !== $this->connection->fetchOne('SELECT 1 FROM '.$table.' WHERE '.$where, array_values($key));
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function text(array $row, string $column): string
    {
        $value = $row[$column] ?? null;

        return \is_string($value) ? $value : throw new UnexpectedValueException(\sprintf('The column "%s" holds no text.', $column));
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function address(array $row, string $column): Address
    {
        return Address::of(self::text($row, $column), $column);
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function optionalAddress(array $row, string $column): ?Address
    {
        return null === ($row[$column] ?? null) ? null : self::address($row, $column);
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function number(array $row, string $column): int
    {
        $value = $row[$column] ?? null;

        return is_numeric($value) ? (int) $value : throw new UnexpectedValueException(\sprintf('The column "%s" holds no number.', $column));
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function moment(array $row, string $column): DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat(self::FORMAT, substr(self::text($row, $column), 0, 19), new DateTimeZone('UTC'));

        return false === $date ? throw new UnexpectedValueException(\sprintf('The column "%s" holds no date.', $column)) : $date;
    }

    public static function date(DateTimeImmutable $date): string
    {
        return $date->setTimezone(new DateTimeZone('UTC'))->format(self::FORMAT);
    }
}
