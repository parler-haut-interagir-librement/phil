<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Infrastructure\Testing;

use Doctrine\ORM\EntityManagerInterface;
use Phil\PrivacyBundle\Domain\Declaration\DeclaredPersonalFields;
use Phil\PrivacyBundle\Domain\Exception\InvalidPrivacyValue;

/**
 * The personal columns of one table, under the store of the erasure report that answers for them, and the rows that hold
 * the person before the erasure: what `AssertsRawErasure` reads in the raw rows.
 *
 * ```php
 * PersonalColumns::named('subscribers', 'newsletter_subscriber', ['email', 'external_id'], ['external_id' => 'u1']);
 * PersonalColumns::declaredOn($entityManager, Member::class, 'members', ['id' => 7]);
 * ```
 *
 * Without rows named, every row of the table holds the person.
 */
final readonly class PersonalColumns
{
    /**
     * @param list<string>                         $columns
     * @param array<string, bool|float|int|string> $subjectRows
     */
    private function __construct(
        public string $store,
        public string $table,
        public array $columns,
        public array $subjectRows,
    ) {
    }

    /**
     * The columns a test names. A table may carry its schema, as in `billing.invoice`; names are read unquoted, as
     * Doctrine writes them.
     *
     * @param list<string>                         $columns
     * @param array<string, bool|float|int|string> $subjectRows column to value, the rows that hold the person
     */
    public static function named(string $store, string $table, array $columns, array $subjectRows = []): self
    {
        if ('' === trim($store)) {
            throw InvalidPrivacyValue::because('The store of personal columns cannot be empty: it is the key of the erasure report that answers for them.');
        }

        if (\in_array('', array_map(trim(...), explode('.', $table, 2)), true)) {
            throw InvalidPrivacyValue::because(\sprintf('The table of the store "%s" cannot be empty, nor its schema.', $store));
        }

        if ([] === $columns) {
            throw InvalidPrivacyValue::because(\sprintf('The store "%s" names no personal column of the table "%s".', $store, $table));
        }

        $named = [];

        foreach ([...$columns, ...array_keys($subjectRows)] as $column) {
            if ('' === trim($column)) {
                throw InvalidPrivacyValue::because(\sprintf('The store "%s" names a column of the table "%s" with no name.', $store, $table));
            }
        }

        foreach ($columns as $column) {
            if (isset($named[$column])) {
                throw InvalidPrivacyValue::because(\sprintf('The store "%s" names the column "%s" twice.', $store, $column));
            }

            $named[$column] = true;
        }

        return new self($store, $table, $columns, $subjectRows);
    }

    /**
     * The columns of the mapped `#[PersonalData]` properties of an entity and its parents, one `PersonalColumns` per
     * table that holds them: a property inherited in joined inheritance is a column of its parent's table. The store is
     * the table's name unless one is given. Properties of embeddables and associations are not read: name their columns
     * with `named()`.
     *
     * @param class-string                         $class
     * @param array<string, bool|float|int|string> $subjectRows column to value, the rows that hold the person
     *
     * @return non-empty-list<self>
     */
    public static function declaredOn(EntityManagerInterface $manager, string $class, ?string $store = null, array $subjectRows = []): array
    {
        $metadata = $manager->getClassMetadata($class);
        $tables = [];

        foreach (DeclaredPersonalFields::of($class) as $field) {
            if (!$metadata->hasField($field->property)) {
                continue;
            }

            $mapping = $metadata->getFieldMapping($field->property);
            $owner = null === $mapping->inherited ? $metadata : $manager->getClassMetadata($mapping->inherited);
            $tables[$owner->getTableName()][] = $mapping->columnName;
        }

        if ([] === $tables) {
            throw InvalidPrivacyValue::because(\sprintf('"%s" declares no mapped #[PersonalData] property.', $class));
        }

        $columns = [];

        foreach ($tables as $table => $names) {
            $columns[] = self::named($store ?? $table, $table, $names, $subjectRows);
        }

        return $columns;
    }
}
