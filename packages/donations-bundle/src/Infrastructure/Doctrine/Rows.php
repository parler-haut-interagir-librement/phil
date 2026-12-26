<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;

/**
 * Reads and writes the values of a row the same way on every driver: moments in UTC, booleans and numbers whatever
 * type a driver returns them as, and the insert-or-update both stores use.
 *
 * @internal
 */
final readonly class Rows
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    /**
     * Updates the row the key names, or inserts it when there is none.
     *
     * @param non-empty-string      $table
     * @param array{id: string}     $key
     * @param array<string, mixed>  $values
     * @param array<string, string> $types
     */
    public function put(string $table, array $key, array $values, array $types): void
    {
        if (false !== $this->connection->fetchOne('SELECT 1 FROM '.$table.' WHERE id = ?', [$key['id']])) {
            $this->connection->update($table, $values, $key, $types);

            return;
        }

        $this->connection->insert($table, $key + $values, $types);
    }

    public function moment(mixed $value): DateTimeImmutable
    {
        $moment = $this->connection->getConfiguration()->getTypeProvider()->get(Types::DATETIME_UTC_IMMUTABLE)->convertToPHPValue($value, $this->connection->getDatabasePlatform());

        return $moment instanceof DateTimeImmutable ? $moment : new DateTimeImmutable('@0');
    }

    public static function bool(mixed $value): bool
    {
        return filter_var($value, \FILTER_VALIDATE_BOOLEAN);
    }

    public static function text(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }

    public static function nullableText(mixed $value): ?string
    {
        return null === $value ? null : self::text($value);
    }

    public static function int(mixed $value): int
    {
        return (int) self::text($value);
    }
}
