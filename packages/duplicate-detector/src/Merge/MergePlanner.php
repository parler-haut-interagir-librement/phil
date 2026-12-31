<?php

declare(strict_types=1);

namespace Phil\DuplicateDetector\Merge;

use Phil\DuplicateDetector\Exception\InvalidMerge;
use Phil\DuplicateDetector\Limits;
use Phil\DuplicateDetector\Record;

/**
 * Plans the merge of records into one that stays, field by field: a value they share or only one holds is kept; where
 * they differ, the value of the record a person chose wins, or the survivor's until someone chooses. A field a record
 * emptied on purpose stays empty until someone chooses otherwise: the value another record still holds may be the one
 * withdrawn.
 */
final readonly class MergePlanner
{
    public function __construct(
        private Limits $limits = new Limits(),
    ) {
    }

    /**
     * @param list<Record>          $merged  the records merged into the survivor
     * @param array<string, string> $choices for a field, the identifier of the record whose value wins
     */
    public function plan(Record $survivor, array $merged, array $choices = []): MergePlan
    {
        $count = \count($merged);

        if (0 === $count || $count > $this->limits->merge) {
            throw InvalidMerge::because(\sprintf('a merge takes 1 to %d records into the survivor; got %d', $this->limits->merge, $count));
        }

        $records = [$survivor, ...$merged];
        $ids = [];
        $fields = [];

        foreach ($records as $record) {
            if (isset($ids[$record->id])) {
                throw InvalidMerge::because(\sprintf('the record "%s" is twice in the merge', $record->id));
            }

            $ids[$record->id] = $record;

            foreach ([...array_keys($record->fields), ...$record->cleared] as $field) {
                $fields[$field] = $field;
            }
        }

        foreach ($choices as $field => $id) {
            if (!isset($fields[$field])) {
                throw InvalidMerge::because(\sprintf('no record of the merge has the field "%s"', $field));
            }

            if (!isset($ids[$id])) {
                throw InvalidMerge::because(\sprintf('the record "%s" chosen for the field "%s" is not in the merge', $id, $field));
            }
        }

        $decisions = [];

        foreach ($fields as $field) {
            $decisions[] = $this->decide($field, $records, $choices[$field] ?? null);
        }

        return new MergePlan($survivor->id, array_map(static fn (Record $record): string => $record->id, $merged), $decisions, $records);
    }

    /**
     * @param list<Record> $records the survivor first
     */
    private function decide(string $field, array $records, ?string $choice): FieldDecision
    {
        $values = [];
        $kept = null;
        $from = null;
        $conflict = false;
        $clearedBy = [];

        foreach ($records as $record) {
            if ($record->isCleared($field)) {
                $clearedBy[] = $record->id;
            }

            $value = $record->value($field);
            $values[$record->id] = $value;

            if (null === $value || '' === trim($value)) {
                continue;
            }

            if (null === $kept) {
                [$kept, $from] = [$value, $record->id];
            } elseif ($value !== $kept) {
                $conflict = true;
            }
        }

        if ([] !== $clearedBy) {
            $conflict = null !== $kept;
            [$kept, $from] = [null, $clearedBy[0]];
        }

        if (null !== $choice) {
            return new FieldDecision($field, $values[$choice], $choice, $values, $conflict, true, $clearedBy);
        }

        return new FieldDecision($field, $kept, $from, $values, $conflict, false, $clearedBy);
    }
}
