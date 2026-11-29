<?php

declare(strict_types=1);

namespace Phil\CustomFields;

use Phil\CustomFields\Exception\InvalidDefinition;

/**
 * Records related to the one a field set describes, by name, with the field set of theirs: the lessons of a course,
 * the lines of an order. A formula aggregates them with `sum`, `avg`, `min`, `max` and `count`.
 */
final readonly class Relation
{
    /**
     * @param string $name lowercase letters, digits and `_`, from a letter, 63 characters at most
     *
     * @throws InvalidDefinition when the name is not valid
     */
    public function __construct(
        public string $name,
        public FieldSet $target,
    ) {
        if (1 !== preg_match('/^[a-z][a-z0-9_]{0,62}$/D', $name) || \in_array($name, Field::RESERVED_KEYS, true)) {
            throw InvalidDefinition::because('A relation name is lowercase letters, digits and "_", from a letter, 63 characters at most, and no word of the formula language.', $name);
        }
    }
}
