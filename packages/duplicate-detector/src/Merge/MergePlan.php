<?php

declare(strict_types=1);

namespace Phil\DuplicateDetector\Merge;

use Phil\DuplicateDetector\Record;

/**
 * A merge proposed to a person, never applied by the library: the record that stays, those merged into it, the value
 * of each field, and the original records, kept whole so that the application can journal the merge and undo it.
 *
 * The application applies it: it writes the fields, rewrites the references to the merged records, redirects their
 * addresses, and records the originals in its journal.
 */
final readonly class MergePlan
{
    /**
     * @param list<string>        $merged    the identifiers merged into the survivor, in the order given
     * @param list<FieldDecision> $fields    one per field any record has, the survivor's first
     * @param list<Record>        $originals the records as they were, the survivor first
     */
    public function __construct(
        public string $survivor,
        public array $merged,
        public array $fields,
        public array $originals,
    ) {
    }

    /**
     * The survivor as it becomes, the fields left empty on purpose named as such.
     */
    public function record(): Record
    {
        $fields = [];
        $cleared = [];

        foreach ($this->fields as $decision) {
            $fields[$decision->field] = $decision->value;

            if ($decision->isCleared()) {
                $cleared[] = $decision->field;
            }
        }

        return new Record($this->survivor, $fields, $cleared);
    }

    /**
     * @return list<FieldDecision>
     */
    public function conflicts(): array
    {
        return array_values(array_filter($this->fields, static fn (FieldDecision $decision): bool => $decision->conflict));
    }

    /**
     * The conflicts no person resolved yet: their value is the survivor's, or the first one given, or
     * none when a record emptied the field.
     *
     * @return list<FieldDecision>
     */
    public function unresolved(): array
    {
        return array_values(array_filter($this->fields, static fn (FieldDecision $decision): bool => $decision->isUnresolved()));
    }

    /**
     * Whether a person chose the value of every conflict.
     */
    public function isResolved(): bool
    {
        return [] === $this->unresolved();
    }
}
