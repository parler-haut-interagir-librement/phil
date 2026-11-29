<?php

declare(strict_types=1);

namespace Phil\CustomFieldsBundle\Application;

use Phil\CustomFields\Audience;
use Phil\CustomFields\Exception\InvalidInput;
use Phil\CustomFields\FieldSet;
use Phil\CustomFields\Record;
use Phil\CustomFields\Validation;
use Phil\CustomFields\Validator;
use Phil\CustomFields\ViolationCode;
use Phil\CustomFields\Visibility;

/**
 * The values of records: checked when they are written, read back for a page, a feed or an export.
 *
 * Nothing is kept between calls: one instance serves every request of a worker.
 */
final readonly class FieldValues
{
    public function __construct(
        private Validator $validator,
        private Exposures $exposures,
    ) {
    }

    /**
     * Checks entered values: a form's data, the body of an API request.
     *
     * @param array<array-key, mixed>     $input   the entered values, by key
     * @param array<string, list<Record>> $related the records of each relation of the set, for its aggregates
     *
     * @throws InvalidInput when a relation is unknown or has too many records
     */
    public function validate(FieldSet $fieldSet, array $input, array $related = []): Validation
    {
        return $this->validator->validate($fieldSet, $input, $related);
    }

    /**
     * The values stored for a record, read back, formulas computed: every field of the set that is not secret, by key.
     *
     * A definition may have changed since the values were written. A value the definition now refuses, or whose key it
     * no longer has, is left out rather than shown; when a required value is then missing, the formulas are not
     * computed and are `null`, the other values staying.
     *
     * @param array<array-key, mixed>     $stored  the stored values, by key: a decoded JSON column
     * @param array<string, list<Record>> $related the records of each relation of the set, for its aggregates
     *
     * @return array<string, int|float|string|bool|list<string>|null>
     *
     * @throws InvalidInput when a relation is unknown or has too many records
     */
    public function read(FieldSet $fieldSet, array $stored, array $related = []): array
    {
        $input = $stored;
        $validation = $this->validator->validate($fieldSet, $input, $related);

        if (!$validation->isValid()) {
            foreach ($validation->violations as $violation) {
                if (ViolationCode::Required !== $violation->code) {
                    unset($input[$violation->field]);
                }
            }

            $validation = $this->validator->validate($fieldSet, $input, $related);
        }

        if ($validation->isValid()) {
            return $this->values($validation->record());
        }

        // A required value is missing: each value left is read on its own, and the formulas stay empty.
        $values = [];

        foreach ($fieldSet->fields as $key => $field) {
            if (Visibility::Secret === $field->visibility) {
                continue;
            }

            $values[$key] = isset($input[$key])
                ? $this->validator->validate(new FieldSet([$field]), [$key => $input[$key]])->record()->get($key)
                : null;
        }

        return $values;
    }

    /**
     * The values one person sees of a record, for the audience of the page, in display order, empty values left out.
     *
     * @param array<array-key, mixed>     $stored  the stored values, by key: a decoded JSON column
     * @param array<string, list<Record>> $related the records of each relation of the set, for its aggregates
     *
     * @return list<ShownValue>
     *
     * @throws InvalidInput when a relation is unknown or has too many records
     */
    public function shown(FieldSet $fieldSet, array $stored, Audience $audience = Audience::Public, array $related = []): array
    {
        $values = $this->read($fieldSet, $stored, $related);
        $shown = [];

        foreach ($this->exposures->for($audience)->visibleFields($fieldSet) as $field) {
            $value = $values[$field->key];

            if (null !== $value && '' !== $value && [] !== $value) {
                $shown[] = new ShownValue($field, $value);
            }
        }

        return $shown;
    }

    /**
     * @return array<string, int|float|string|bool|list<string>|null>
     */
    private function values(Record $record): array
    {
        $values = [];

        foreach ($record->fieldSet->fields as $key => $field) {
            if (Visibility::Secret !== $field->visibility) {
                $values[$key] = $record->get($key);
            }
        }

        return $values;
    }
}
