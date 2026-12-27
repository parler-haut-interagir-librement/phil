<?php

declare(strict_types=1);

namespace Phil\CustomFields;

use Phil\CustomFields\Exception\InvalidInput;

/**
 * The checked values of one record, formulas computed, as the validator gives them.
 *
 * Values are typed by their field: a string for a text, a choice, a decimal (`"12.50"`) and a date (`"2026-11-29"`), an
 * integer, a boolean, a list of strings for a multiple choice, and an integer, a float or a boolean for a formula.
 * `null` is a field without value.
 */
final readonly class Record
{
    /**
     * @param array<string, int|float|string|bool|list<string>|null> $values every field of the set, by key
     * @param array<string, int|float|string|bool|list<string>|null> $hidden the fields their condition hides, by key, with
     *                                                                       the value each had before
     *
     * @internal built by the validator
     */
    public function __construct(
        public FieldSet $fieldSet,
        private array $values,
        private array $hidden = [],
    ) {
    }

    /**
     * Whether the values of the record show a field: its condition is met, or it has none. The value of a hidden field
     * is `null`.
     *
     * @throws InvalidInput when the field does not exist
     */
    public function isShown(string $key): bool
    {
        return !\array_key_exists($this->fieldSet->field($key)->key, $this->hidden);
    }

    /**
     * The value of a field that is not secret.
     *
     * @return int|float|string|bool|list<string>|null
     *
     * @throws InvalidInput when the field does not exist or is secret
     */
    public function get(string $key): int|float|string|bool|array|null
    {
        if (Visibility::Secret === $this->fieldSet->field($key)->visibility) {
            throw InvalidInput::because(\sprintf('The field "%s" is secret: read it through secret().', $key));
        }

        return $this->values[$key];
    }

    /**
     * The value of a secret field, for the application's own use: never for a page.
     *
     * @return int|float|string|bool|list<string>|null
     *
     * @throws InvalidInput when the field does not exist or is not secret
     */
    public function secret(string $key): int|float|string|bool|array|null
    {
        if (Visibility::Secret !== $this->fieldSet->field($key)->visibility) {
            throw InvalidInput::because(\sprintf('The field "%s" is not secret: read it through get().', $key));
        }

        return $this->values[$key];
    }

    /**
     * What to store: the entered values that are neither secret nor empty, by key, and those hidden fields had before.
     * Formulas are left out, since the
     * validator computes them again when the record is read back.
     *
     * @return array<string, int|float|string|bool|list<string>>
     */
    public function stored(): array
    {
        return $this->pick(false);
    }

    /**
     * The secret values that are not empty, by key, for an encrypted store kept apart from the other values.
     *
     * @return array<string, int|float|string|bool|list<string>>
     */
    public function secrets(): array
    {
        return $this->pick(true);
    }

    /**
     * What formulas read of the record: the numbers and booleans that are not secret, decimals as floats.
     *
     * @return array<string, int|float|bool|null>
     */
    public function forFormulas(): array
    {
        $values = [];

        foreach ($this->fieldSet->fields as $key => $field) {
            if (!$field->type->isReadableByFormulas() || Visibility::Secret === $field->visibility) {
                continue;
            }

            $value = $this->values[$key];
            $values[$key] = \is_string($value) ? (float) $value : (\is_array($value) ? null : $value);
        }

        return $values;
    }

    /**
     * @return array<string, int|float|string|bool|list<string>>
     */
    private function pick(bool $secret): array
    {
        $picked = [];

        foreach ($this->fieldSet->fields as $key => $field) {
            $value = $this->isShown($key) ? $this->values[$key] : $this->hidden[$key];

            if (FieldType::Formula === $field->type || null === $value || $secret !== (Visibility::Secret === $field->visibility)) {
                continue;
            }

            $picked[$key] = $value;
        }

        return $picked;
    }
}
