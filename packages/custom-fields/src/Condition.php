<?php

declare(strict_types=1);

namespace Phil\CustomFields;

use Phil\CustomFields\Exception\InvalidDefinition;

/**
 * When a field is shown: another field of the record has one of these values, or for a multiple choice, one of them among
 * its own. A field without value matches none.
 *
 * The field set checks the condition when it is built: the other field exists and accepts these values, no field waits
 * for itself, and the people who see the field may see the one it depends on.
 */
final readonly class Condition
{
    /** @var non-empty-list<int|float|string|bool> */
    public array $values;

    /**
     * @param string                $field  the key of the field read
     * @param int|float|string|bool $values its values, any of which shows the field, written as when they are entered
     *
     * @throws InvalidDefinition when no value is given, or more than a choice field has choices
     */
    public function __construct(
        public string $field,
        int|float|string|bool ...$values,
    ) {
        if ([] === $values || \count($values) > Field::MAX_CHOICES) {
            throw InvalidDefinition::because(\sprintf('A condition names from 1 to %d values.', Field::MAX_CHOICES), $field);
        }

        $this->values = array_values($values);
    }
}
