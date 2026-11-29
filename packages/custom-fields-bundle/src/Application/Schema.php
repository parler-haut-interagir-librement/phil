<?php

declare(strict_types=1);

namespace Phil\CustomFieldsBundle\Application;

use Phil\CustomFields\Exception\InvalidDefinition;
use Phil\CustomFields\Exception\InvalidInput;
use Phil\CustomFields\FieldSet;
use Phil\CustomFields\Kits;

/**
 * The custom fields of one kind of record — a course, a learner, a product —: the fields every record of that kind has,
 * with the relations its formulas aggregate, and the kits that add fields to some records only.
 */
final readonly class Schema
{
    /** A name is lowercase letters, digits, `_`, `-` and `.`, from a letter, 64 characters at most. */
    public const string NAME_PATTERN = '/^[a-z][a-z0-9_.-]{0,63}$/D';

    /**
     * @throws InvalidInput when the name does not match NAME_PATTERN
     */
    public function __construct(
        public string $name,
        public FieldSet $fields,
        public Kits $kits = new Kits(),
    ) {
        if (1 !== preg_match(self::NAME_PATTERN, $name)) {
            throw InvalidInput::because(\sprintf('A schema name is lowercase letters, digits, "_", "-" and ".", from a letter, 64 characters at most; "%s" is not.', $name));
        }
    }

    /**
     * The field set of one record: the schema's own fields, then the fields of every kit that applies to one of its
     * categories or was chosen for it.
     *
     * @param list<string> $categories the record's category and the categories above it
     * @param list<string> $chosen     the names of the kits chosen for this record
     *
     * @throws InvalidDefinition when two kits, or a kit and the schema, bring the same key, or a formula does not fit
     * @throws InvalidInput      when a chosen kit does not exist
     */
    public function fieldSet(array $categories = [], array $chosen = []): FieldSet
    {
        if ([] === $categories && [] === $chosen) {
            return $this->fields;
        }

        return $this->kits->fieldSet($categories, array_values($this->fields->fields), $chosen, array_values($this->fields->relations));
    }
}
