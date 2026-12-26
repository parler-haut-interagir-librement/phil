<?php

declare(strict_types=1);

namespace Phil\CustomFields;

use Phil\CustomFields\Exception\InvalidInput;
use Phil\CustomFields\Internal\Normalizer;

/**
 * Checks the values entered for a record against its field set and computes its formulas.
 *
 * A missing value, `null`, `""` and `[]` are a field without value: its default when it has one, else a violation
 * when it is required. A key the set does not have is a violation, and so is a value given for a formula. The
 * formulas are computed only when every entered value is accepted, from the record and its related records.
 *
 * A field its condition hides is not read: what is entered for it is ignored, it is never missing, and formulas read it as
 * a field without value. A field that depends on a hidden or a refused one is hidden too.
 *
 * The validator keeps nothing between calls: one instance serves every request of a worker.
 */
final readonly class Validator
{
    public const int DEFAULT_MAX_RELATED = 10_000;

    /**
     * @param int $maxRelated the most records of one relation a validation reads, from 1 to 1,000,000
     */
    public function __construct(
        private int $maxRelated = self::DEFAULT_MAX_RELATED,
    ) {
        if ($maxRelated < 1 || $maxRelated > 1_000_000) {
            throw InvalidInput::because('A validation reads from 1 to 1,000,000 related records.');
        }
    }

    /**
     * @param array<array-key, mixed>     $input   the entered values, by key: a form's data, a decoded JSON column
     * @param array<string, list<Record>> $related the records of each relation of the set, for its aggregates
     * @param array<array-key, mixed>     $stored  the values the record had, by key: a field its condition hides keeps
     *                                             its own there, whatever is entered for it
     *
     * @throws InvalidInput when a relation is unknown or has too many records
     */
    public function validate(FieldSet $fieldSet, array $input, array $related = [], array $stored = []): Validation
    {
        foreach ($related as $name => $records) {
            if (!isset($fieldSet->relations[$name])) {
                throw InvalidInput::because(\sprintf('The field set has no relation "%s".', $name));
            }

            if (\count($records) > $this->maxRelated) {
                throw InvalidInput::because(\sprintf('A validation reads at most %d records of a relation.', $this->maxRelated));
            }
        }

        $violations = [];

        foreach (array_keys($input) as $key) {
            if (!isset($fieldSet->fields[$key])) {
                $violations[] = new Violation((string) $key, ViolationCode::Unknown);
            }
        }

        $values = [];
        $hidden = [];
        $refused = [];

        foreach ($fieldSet->conditionOrder as $key) {
            $field = $fieldSet->fields[$key];
            $raw = $input[$key] ?? null;
            $values[$key] = null;

            if (!$fieldSet->shows($key, $values)) {
                $hidden[$key] = $this->kept($stored[$key] ?? null);

                continue;
            }

            if (null === $raw || '' === $raw || [] === $raw) {
                if (null !== $field->default) {
                    $values[$key] = $field->default;
                } elseif ($field->required) {
                    $refused[$key] = new Violation($key, ViolationCode::Required);
                }

                continue;
            }

            [$value, $violation] = Normalizer::normalize($field, $raw);

            if (null !== $violation) {
                $refused[$key] = $violation;

                continue;
            }

            $values[$key] = $value;
        }

        foreach (array_keys($fieldSet->fields) as $key) {
            if (isset($refused[$key])) {
                $violations[] = $refused[$key];
            }
        }

        return new Validation($violations, [] === $violations ? $this->compute($fieldSet, $values, $related, $hidden) : null, array_keys($hidden));
    }

    /**
     * A stored value kept as it is: the definition may have changed since, and it is read again when its field is shown.
     *
     * @return int|float|string|bool|list<string>|null
     */
    private function kept(mixed $value): int|float|string|bool|array|null
    {
        if (\is_array($value)) {
            $texts = array_values(array_filter($value, is_string(...)));

            return [] === $texts ? null : $texts;
        }

        return \is_scalar($value) && '' !== $value ? $value : null;
    }

    /**
     * @param array<string, int|string|bool|list<string>|null>       $values
     * @param array<string, list<Record>>                            $related
     * @param array<string, int|float|string|bool|list<string>|null> $hidden
     */
    private function compute(FieldSet $fieldSet, array $values, array $related, array $hidden): Record
    {
        $readable = new Record($fieldSet, $values)->forFormulas();
        $rows = array_map(
            static fn (array $records): array => array_map(static fn (Record $record): array => $record->forFormulas(), $records),
            $related,
        );

        foreach ($fieldSet->formulaOrder as $key) {
            if (\array_key_exists($key, $hidden)) {
                continue;
            }

            $field = $fieldSet->fields[$key];
            $result = $this->finish($field->formula?->evaluate($readable, $rows), $field->scale);
            $readable[$key] = $result;
            $values[$key] = $result;
        }

        return new Record($fieldSet, $values, $hidden);
    }

    private function finish(int|float|bool|null $result, int $scale): int|float|bool|null
    {
        if (\is_bool($result) || null === $result || (\is_int($result) && 0 === $scale)) {
            return $result;
        }

        $rounded = round($result, $scale);

        if (0 !== $scale) {
            return $rounded;
        }

        return abs($rounded) < 9.0E18 ? (int) $rounded : null;
    }
}
