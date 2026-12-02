<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Infrastructure\Testing;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Name\Identifier;
use Doctrine\DBAL\Schema\Name\OptionallyQualifiedName;
use Phil\PrivacyBundle\Domain\Exception\InvalidPrivacyValue;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;

/**
 * The values the personal columns held before an erasure, read in the raw rows with Doctrine DBAL, and what is left of
 * them after it: the check behind `AssertsRawErasure`.
 *
 * **Raw rows, not entities.** The rows are read by SQL, past every filter, cache and identity map, so that a row only
 * hidden — soft deleted, deactivated, filtered by a tenant — still counts. After the erasure, each personal column is
 * read in every row of its table, so that a value moved to another row counts too: the fixture gives the person values
 * no other row holds.
 *
 * A value survives when a column still holds it, or, from four bytes, a value that contains it without regard to the
 * case of ASCII letters: `erased-ada@example.com` still holds `ada@example.com`. A store the report gives `Survives` or
 * `AwaitsExpiry` is not read after: keeping its data is the answer the report gives. Every other effect, `Redacted` and
 * `Pseudonymised` included, must leave none of the values of the columns named.
 */
final readonly class PersonalValues
{
    /**
     * The length from which a value is also looked for inside the values left.
     */
    public const int CONTAINED_FROM = 4;

    /**
     * @param list<array{columns: PersonalColumns, values: array<string, array<int, string>>}> $stores the values found, by column
     */
    private function __construct(
        private array $stores,
    ) {
    }

    /**
     * Reads the values of the personal columns in the rows that hold the person: neither nulls nor empty strings.
     */
    public static function before(Connection $connection, PersonalColumns ...$stores): self
    {
        $read = [];

        foreach ($stores as $store) {
            $conditions = [];

            foreach (array_keys($store->subjectRows) as $column) {
                $conditions[] = self::column($connection, $column).' = ?';
            }

            $rows = $connection->fetchAllAssociative(
                self::select($connection, $store).([] === $conditions ? '' : ' WHERE '.implode(' AND ', $conditions)),
                array_values($store->subjectRows),
            );
            $values = [];

            foreach ($store->columns as $column) {
                $values[$column] = array_filter(
                    array_map(static fn (array $row): ?string => self::text($row[$column] ?? null), $rows),
                    static fn (?string $value): bool => null !== $value && '' !== $value,
                );
            }

            $read[] = ['columns' => $store, 'values' => $values];
        }

        return new self($read);
    }

    /**
     * The stores whose rows held no personal value: a check on them would prove nothing.
     *
     * @return list<string>
     */
    public function empty(): array
    {
        $empty = [];

        foreach ($this->stores as $store) {
            if ([] === array_merge(...array_values($store['values']))) {
                $empty[] = \sprintf('%s (%s)', $store['columns']->store, $store['columns']->table);
            }
        }

        return $empty;
    }

    /**
     * What is left of the values read before, one line per value found, and per store the report does not name. With
     * no report, every store is read.
     *
     * @return list<string>
     */
    public function survivorsAfter(Connection $connection, ?ErasureReport $report = null): array
    {
        $survivors = [];

        foreach ($this->stores as $store) {
            $columns = $store['columns'];
            $effect = $report instanceof ErasureReport ? ($report->effects[$columns->store] ?? null) : null;

            if ($report instanceof ErasureReport && !$effect instanceof ErasureEffect) {
                $survivors[] = \sprintf('The erasure report of "%s" does not name the store "%s".', $report->module->value, $columns->store);

                continue;
            }

            if (ErasureEffect::Survives === $effect || ErasureEffect::AwaitsExpiry === $effect) {
                continue;
            }

            array_push($survivors, ...$this->found($connection, $store['columns'], $store['values'], $effect));
        }

        return array_values(array_unique($survivors));
    }

    /**
     * @param array<string, array<int, string>> $values the values read before, by column
     *
     * @return list<string>
     */
    private function found(Connection $connection, PersonalColumns $columns, array $values, ?ErasureEffect $effect): array
    {
        $found = [];

        foreach ($connection->fetchAllAssociative(self::select($connection, $columns)) as $row) {
            foreach ($values as $column => $originals) {
                $now = self::text($row[$column] ?? null);

                foreach ($originals as $original) {
                    if (null !== $now && self::holds($now, $original)) {
                        $found[] = \sprintf('%s.%s still holds "%s"%s.', $columns->table, $column, $original, $effect instanceof ErasureEffect ? ', reported '.$effect->value : '');
                    }
                }
            }
        }

        return $found;
    }

    /**
     * Whether a value left holds the original one: the same, or, from `CONTAINED_FROM` bytes, inside it.
     */
    public static function holds(string $now, string $original): bool
    {
        if ($now === $original) {
            return true;
        }

        return \strlen($original) >= self::CONTAINED_FROM && str_contains(strtolower($now), strtolower($original));
    }

    private static function select(Connection $connection, PersonalColumns $store): string
    {
        $parts = array_map(self::name(...), explode('.', $store->table, 2));
        $table = 2 === \count($parts) ? OptionallyQualifiedName::unquoted($parts[1], $parts[0]) : OptionallyQualifiedName::unquoted($parts[0]);
        $platform = $connection->getDatabasePlatform();

        return \sprintf(
            'SELECT %s FROM %s',
            implode(', ', array_map(static fn (string $column): string => self::column($connection, $column).' AS '.$connection->quoteSingleIdentifier($column), $store->columns)),
            $table->toSQL($platform),
        );
    }

    private static function column(Connection $connection, string $column): string
    {
        return Identifier::unquoted(self::name($column))->toSQL($connection->getDatabasePlatform());
    }

    /**
     * @return non-empty-string
     */
    private static function name(string $name): string
    {
        return '' === $name ? throw InvalidPrivacyValue::because('A table or a column of personal columns has an empty name.') : $name;
    }

    /**
     * A raw value as text: a stream of a binary column read whole, a boolean as `1` or `0`.
     */
    private static function text(mixed $value): ?string
    {
        if (\is_resource($value)) {
            $value = stream_get_contents($value);
        }

        return match (true) {
            \is_string($value) => $value,
            \is_bool($value) => $value ? '1' : '0',
            \is_int($value), \is_float($value) => (string) $value,
            default => null,
        };
    }
}
