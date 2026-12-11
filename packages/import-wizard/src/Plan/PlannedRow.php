<?php

declare(strict_types=1);

namespace Phil\ImportWizard\Plan;

use DateTimeImmutable;
use Phil\ImportWizard\Source\RowOrigin;

/**
 * A row the import writes: its physical line, whether it creates or updates, its natural key, the values of the columns
 * the file maps — null for an empty cell, so that an update clears it —, the line of the row of the same file each
 * reference points to, written before it, its cells as written, for the rejected-rows file should the target refuse it,
 * for an update the fields it changes, the columns whose cell says the value is unknown — left out of the values, so that
 * an update keeps what the record holds —, and, from a combined source, where it comes from.
 */
final readonly class PlannedRow
{
    /**
     * @param array<string, string|int|bool|DateTimeImmutable|null> $values    by column, the columns the file maps only
     * @param array<string, int>                                    $dependsOn the line of the row each reference column points to
     * @param list<string>                                          $cells
     * @param list<FieldChange>|null                                $changes   null unless the row updates and the lookup
     *                                                                         tells the values of its record
     * @param list<string>                                          $unknown   the columns marked unknown, in the order of the profile
     */
    public function __construct(
        public int $line,
        public RowAction $action,
        public NaturalKey $key,
        public array $values,
        public array $dependsOn,
        public array $cells,
        public ?array $changes = null,
        public array $unknown = [],
        public ?RowOrigin $origin = null,
    ) {
    }

    /**
     * Whether the file maps the column: an update leaves the columns it does not map as they are.
     */
    public function has(string $column): bool
    {
        return \array_key_exists($column, $this->values);
    }

    public function value(string $column): string|int|bool|DateTimeImmutable|null
    {
        return $this->values[$column] ?? null;
    }
}
