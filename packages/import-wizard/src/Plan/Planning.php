<?php

declare(strict_types=1);

namespace Phil\ImportWizard\Plan;

use DateTimeImmutable;
use Phil\ImportWizard\Contract\CurrentValues;
use Phil\ImportWizard\Contract\KeyLookup;
use Phil\ImportWizard\Profile\Column;
use Phil\ImportWizard\Profile\ColumnType;
use Phil\ImportWizard\Profile\ImportProfile;
use Phil\ImportWizard\Profile\Reference;
use Phil\ImportWizard\Profile\Total;
use Phil\ImportWizard\Source\RowOrigin;
use Phil\ImportWizard\Source\SourceRow;

/**
 * Internal: the working state of one dry run, made for one call of `ImportPlanner::plan()` and dropped after it.
 */
final class Planning
{
    public const int LOOKUP_CHUNK = 500;

    /** @var array<int, Column> */
    private readonly array $columns;

    /** @var array<int, array{values: array<string, string|int|bool|DateTimeImmutable|null>, key: NaturalKey}> */
    private array $candidates = [];

    /** @var array<int, list<string>> */
    private array $cells = [];

    /** @var array<int, non-empty-list<CellError>> */
    private array $errors = [];

    /** @var array<string, int> the line of each natural key of the file */
    private array $lines = [];

    /** @var array<int, array<string, int>> the line each reference of a row points to in the file */
    private array $dependencies = [];

    /** @var array<string, array<string, NaturalKey>> the keys looked up outside the file, by type */
    private array $outside = [];

    /** @var array<int, array<string, array{string, string}>> the type and key each reference of a row points to outside the file */
    private array $pending = [];

    /** @var array<int, array<string, int>> the references of a row that close a cycle */
    private array $cycles = [];

    /** @var array<int, list<string>> the first distinct cells of each watched header, by position */
    private array $samples = [];

    /** @var array<int, non-empty-list<string>> the columns marked unknown of each row */
    private array $unknown = [];

    /** @var array<int, RowOrigin|null> where each row of a combined source comes from */
    private array $origins = [];

    private readonly ?TotalRows $totals;

    /**
     * @param array<int, string> $resolved the column of each header, by position
     * @param list<int>          $watched  the positions of the headers whose first cells are kept for the preview
     */
    public function __construct(
        private readonly ImportProfile $profile,
        array $resolved,
        private readonly int $headerCount,
        private readonly array $watched = [],
    ) {
        $columns = [];

        foreach ($resolved as $index => $name) {
            if (($column = $profile->column($name)) instanceof Column) {
                $columns[$index] = $column;
            }
        }

        $this->columns = $columns;
        $total = $profile->total;
        $this->totals = $total instanceof Total ? new TotalRows($total, $resolved) : null;
    }

    public function read(SourceRow $row): void
    {
        if ($row->isBlank()) {
            return;
        }

        $this->origins[$row->line] = $row->origin;

        if (true === $this->totals?->isTotal($row)) {
            $error = $this->totals->keep($row);

            if ($error instanceof CellError) {
                $this->cells[$row->line] = $row->cells;
                $this->errors[$row->line] = [$error];
            }

            return;
        }

        $this->sample($row);
        $errors = [];
        $unknown = [];

        if ($row->malformed) {
            $errors[] = new CellError(null, Reason::MalformedRow);
        }

        if ([] !== array_filter(\array_slice($row->cells, $this->headerCount), static fn (string $cell): bool => '' !== trim($cell))) {
            $errors[] = new CellError(null, Reason::TooManyCells);
        }

        $values = [];

        foreach ($this->columns as $index => $column) {
            $value = $column->read(trim($row->cells[$index] ?? ''));

            if (Reason::Unknown === $value && !$column->required) {
                $unknown[] = $column->name;
            } elseif ($value instanceof Reason) {
                $errors[] = new CellError($column->name, $value, $this->detail($column, $value));
            } else {
                $values[$column->name] = $value;
            }
        }

        if ([] === $errors) {
            foreach ($this->profile->rules as $rule) {
                $errors = [...$errors, ...$rule->check($values)];
            }
        }

        $this->cells[$row->line] = $row->cells;

        if ([] !== $errors) {
            $this->errors[$row->line] = $errors;

            return;
        }

        // The key columns are required: a row without errors holds a value in each.
        $key = new NaturalKey(array_map(static fn (string $name): string => ColumnType::text($values[$name] ?? ''), $this->profile->naturalKey));
        $first = $this->lines[$key->toString()] ?? null;

        if (null !== $first) {
            $this->errors[$row->line] = [new CellError(null, Reason::DuplicateKey, null, $first)];

            return;
        }

        $this->lines[$key->toString()] = $row->line;
        $this->candidates[$row->line] = ['values' => $values, 'key' => $key];

        if ([] !== $unknown) {
            $this->unknown[$row->line] = $unknown;
        }
    }

    /**
     * The total the file declares against the sum of the rows written, null when the profile declares no total.
     *
     * @param list<PlannedRow> $rows
     */
    public function total(array $rows): ?TotalCheck
    {
        return $this->totals?->check($rows);
    }

    /**
     * @return array{list<PlannedRow>, list<RowRejection>}
     */
    public function decide(KeyLookup $lookup): array
    {
        $this->link();
        $existing = $this->lookUp($lookup);

        foreach ($this->pending as $line => $references) {
            foreach ($references as $column => [$type, $key]) {
                if (!isset($existing[$type][$key])) {
                    $this->errors[$line][] = new CellError($column, Reason::UnknownReference, $type);
                }
            }
        }

        $writable = [];

        foreach ($this->order() as $line) {
            foreach ($this->cycles[$line] ?? [] as $column => $target) {
                $this->errors[$line][] = new CellError($column, Reason::ReferenceCycle, null, $target);
            }

            foreach ($this->dependencies[$line] ?? [] as $column => $target) {
                if (isset($this->errors[$target]) && !isset($this->errors[$line])) {
                    $this->errors[$line] = [new CellError($column, Reason::ReferenceRejected, null, $target)];
                }
            }

            if (!isset($this->errors[$line])) {
                $writable[] = $line;
            }
        }

        $updated = $existing[$this->profile->type] ?? [];
        $current = $lookup instanceof CurrentValues ? $this->current($lookup, $writable, $updated) : [];
        $rows = [];

        foreach ($writable as $line) {
            $candidate = $this->candidates[$line];
            $key = $candidate['key']->toString();
            $action = isset($updated[$key]) ? RowAction::Update : RowAction::Create;
            $changes = RowAction::Update === $action && isset($current[$key]) ? $this->changes($candidate['values'], $current[$key]) : null;
            $rows[] = new PlannedRow($line, $action, $candidate['key'], $candidate['values'], $this->dependencies[$line] ?? [], $this->cells[$line], $changes, $this->unknown[$line] ?? [], $this->origins[$line]);
        }

        ksort($this->errors);
        $rejections = [];

        foreach ($this->errors as $line => $errors) {
            $rejections[] = new RowRejection($line, $this->cells[$line], $errors, $this->origins[$line]);
        }

        return [$rows, $rejections];
    }

    /**
     * @return array<int, list<string>> the first distinct cells that are not blank of each watched header, by position
     */
    public function samples(): array
    {
        return $this->samples;
    }

    private function sample(SourceRow $row): void
    {
        foreach ($this->watched as $position) {
            $cell = trim($row->cells[$position] ?? '');
            $kept = $this->samples[$position] ?? [];

            if ('' !== $cell && \count($kept) < NewColumn::SAMPLES && !\in_array($cell, $kept, true)) {
                $this->samples[$position] = [...$kept, $cell];
            }
        }
    }

    /**
     * The values the records of the rows that update hold, asked in chunks.
     *
     * @param list<int>                 $lines
     * @param array<string, NaturalKey> $updated the keys of the records of the profile's type that exist
     *
     * @return array<string, array<string, string|int|bool|DateTimeImmutable|null>>
     */
    private function current(CurrentValues $lookup, array $lines, array $updated): array
    {
        $keys = [];

        foreach ($lines as $line) {
            $key = $this->candidates[$line]['key'];

            if (isset($updated[$key->toString()])) {
                $keys[] = $key;
            }
        }

        $current = [];

        foreach (array_chunk($keys, self::LOOKUP_CHUNK) as $chunk) {
            $current = [...$current, ...$lookup->current($this->profile->type, $chunk)];
        }

        return $current;
    }

    /**
     * The fields whose value differs from the record's, compared as text, an empty text as an empty field.
     *
     * @param array<string, string|int|bool|DateTimeImmutable|null> $values
     * @param array<string, string|int|bool|DateTimeImmutable|null> $record
     *
     * @return list<FieldChange>
     */
    private function changes(array $values, array $record): array
    {
        $changes = [];

        foreach ($values as $column => $value) {
            if (!\array_key_exists($column, $record)) {
                continue;
            }

            $before = $this->text($record[$column]);
            $after = $this->text($value);

            if ($before !== $after) {
                $changes[] = new FieldChange($column, $before, $after);
            }
        }

        return $changes;
    }

    private function text(string|int|bool|DateTimeImmutable|null $value): ?string
    {
        $text = null === $value ? '' : ColumnType::text($value);

        return '' === $text ? null : $text;
    }

    /**
     * Sorts the references of each row into those whose record is in the file and those to look up outside it.
     */
    private function link(): void
    {
        foreach ($this->candidates as $line => $candidate) {
            foreach ($this->columns as $column) {
                $value = $candidate['values'][$column->name] ?? null;

                if (!$column->reference instanceof Reference || null === $value) {
                    continue;
                }

                $type = $column->reference->type;
                $key = new NaturalKey([ColumnType::text($value)]);
                $text = $key->toString();

                if ($type === $this->profile->type && $text === $candidate['key']->toString()) {
                    $this->errors[$line][] = new CellError($column->name, Reason::SelfReference);
                } elseif ($type === $this->profile->type && isset($this->lines[$text])) {
                    $this->dependencies[$line][$column->name] = $this->lines[$text];
                } else {
                    $this->outside[$type][$text] = $key;
                    $this->pending[$line][$column->name] = [$type, $text];
                }
            }
        }
    }

    /**
     * @return array<string, array<string, NaturalKey>> the keys that exist, by type
     */
    private function lookUp(KeyLookup $lookup): array
    {
        $wanted = $this->outside;

        foreach ($this->candidates as $candidate) {
            $wanted[$this->profile->type][$candidate['key']->toString()] = $candidate['key'];
        }

        $existing = [];

        foreach ($wanted as $type => $keys) {
            foreach (array_chunk($keys, self::LOOKUP_CHUNK) as $chunk) {
                foreach ($lookup->existing($type, $chunk) as $found) {
                    $existing[$type][$found->toString()] = $found;
                }
            }
        }

        return $existing;
    }

    /**
     * The lines of the rows that may be written, each after the rows it refers to; the rows of a cycle are refused.
     *
     * @return list<int>
     */
    private function order(): array
    {
        // true while a row is being walked, false once it is ordered.
        $state = [];
        $order = [];

        foreach (array_keys($this->candidates) as $root) {
            if (isset($state[$root])) {
                continue;
            }

            $state[$root] = true;
            $stack = [[$root, $this->dependencies[$root] ?? []]];
            $positions = [$root => 0];

            while ([] !== $stack) {
                $top = \count($stack) - 1;
                $next = array_shift($stack[$top][1]);

                if (null === $next) {
                    $done = array_pop($stack)[0];
                    $state[$done] = false;
                    $order[] = $done;
                } elseif (!isset($state[$next])) {
                    $state[$next] = true;
                    $positions[$next] = \count($stack);
                    $stack[] = [$next, $this->dependencies[$next] ?? []];
                } elseif ($state[$next]) {
                    $this->refuseCycle(array_column(\array_slice($stack, $positions[$next]), 0));
                }
            }
        }

        return $order;
    }

    /**
     * @param list<int> $members
     */
    private function refuseCycle(array $members): void
    {
        foreach ($members as $line) {
            foreach ($this->dependencies[$line] ?? [] as $column => $target) {
                if (\in_array($target, $members, true)) {
                    $this->cycles[$line][$column] = $target;
                }
            }
        }
    }

    private function detail(Column $column, Reason $reason): ?string
    {
        return match ($reason) {
            Reason::NotAllowed => implode(', ', $column->choices),
            Reason::TooLong => 'at most '.$column->maxLength.' characters',
            default => null,
        };
    }
}
