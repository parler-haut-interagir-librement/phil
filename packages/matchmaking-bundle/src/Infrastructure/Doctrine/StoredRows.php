<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Phil\MatchmakingBundle\Domain\Exception\StoredRowUnreadable;

/**
 * How the stores write a row and read its values back, refusing any value the bundle does not write.
 */
final class StoredRows
{
    private const string FORMAT = 'Y-m-d H:i:s';

    private function __construct()
    {
    }

    /**
     * An `UPDATE`; when no row exists yet, an `INSERT`, and when a concurrent request inserted it first — the key
     * refuses the second —, the `UPDATE` again.
     *
     * @param non-empty-string     $table
     * @param array<string, mixed> $key
     * @param array<string, mixed> $values
     */
    public static function upsert(Connection $connection, string $table, array $key, array $values): void
    {
        if ($connection->update($table, $values, $key) > 0) {
            return;
        }

        if (!self::insert($connection, $table, $key + $values)) {
            // A concurrent save inserted the row first, or MySQL counted no change for a row that held these values.
            $connection->update($table, $values, $key);
        }
    }

    /**
     * An `INSERT`, or false when a unique key of the table refuses the row. It runs in a transaction of its own, a
     * savepoint when the application's is open, so that the refusal does not abort the application's transaction on
     * PostgreSQL.
     *
     * @param non-empty-string     $table
     * @param array<string, mixed> $row
     */
    public static function insert(Connection $connection, string $table, array $row): bool
    {
        try {
            $connection->transactional(static fn (Connection $transaction): int|string => $transaction->insert($table, $row));
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    /**
     * An instant as the tables keep it: UTC, to the second.
     */
    public static function write(DateTimeImmutable $instant): string
    {
        return $instant->setTimezone(new DateTimeZone('UTC'))->format(self::FORMAT);
    }

    public static function writeOrNull(?DateTimeImmutable $instant): ?string
    {
        return $instant instanceof DateTimeImmutable ? self::write($instant) : null;
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function instant(array $row, string $column, string $table): DateTimeImmutable
    {
        $value = $row[$column] ?? null;

        if (\is_string($value)) {
            $instant = DateTimeImmutable::createFromFormat(self::FORMAT, substr($value, 0, 19), new DateTimeZone('UTC'));

            if ($instant instanceof DateTimeImmutable) {
                return $instant;
            }
        }

        throw StoredRowUnreadable::column($table, $column);
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function instantOrNull(array $row, string $column, string $table): ?DateTimeImmutable
    {
        return null === ($row[$column] ?? null) ? null : self::instant($row, $column, $table);
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function text(array $row, string $column, string $table): string
    {
        $value = $row[$column] ?? null;

        if (!\is_string($value)) {
            throw StoredRowUnreadable::column($table, $column);
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function textOrNull(array $row, string $column, string $table): ?string
    {
        return null === ($row[$column] ?? null) ? null : self::text($row, $column, $table);
    }

    /**
     * An integer, which some drivers hand back as a string of digits.
     *
     * @param array<string, mixed> $row
     */
    public static function integer(array $row, string $column, string $table): int
    {
        $value = $row[$column] ?? null;

        if (\is_string($value) && 1 === preg_match('/^-?\d{1,18}$/D', $value)) {
            return (int) $value;
        }

        if (!\is_int($value)) {
            throw StoredRowUnreadable::column($table, $column);
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function integerOrNull(array $row, string $column, string $table): ?int
    {
        return null === ($row[$column] ?? null) ? null : self::integer($row, $column, $table);
    }
}
