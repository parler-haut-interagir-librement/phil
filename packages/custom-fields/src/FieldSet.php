<?php

declare(strict_types=1);

namespace Phil\CustomFields;

use Phil\CustomFields\Exception\InvalidDefinition;
use Phil\CustomFields\Exception\InvalidInput;
use Phil\CustomFields\Internal\Normalizer;

/**
 * The fields of one kind of record, in display order, and the relations its formulas aggregate.
 *
 * Building a field set checks its formulas against it: each reads fields that exist and that a formula can read, none
 * depends on itself, and none shows a value to people who may not see one of the values it reads. The formulas are
 * then put in the order they are computed.
 */
final readonly class FieldSet
{
    public const int MAX_FIELDS = 500;

    public const int MAX_RELATIONS = 32;

    /** @var array<string, Field> the fields, by key, in display order */
    public array $fields;

    /** @var array<string, Relation> the relations, by name */
    public array $relations;

    /** @var list<string> the keys of the formula fields, each after the formulas it reads */
    public array $formulaOrder;

    /** @var list<string> the keys of every field, each after the field its condition reads */
    public array $conditionOrder;

    /** @var array<string, list<int|string|bool>> the values that show each field with a condition, as its source keeps them */
    private array $showing;

    /**
     * @param list<Field>    $fields
     * @param list<Relation> $relations
     *
     * @throws InvalidDefinition when a key is given twice, a limit is crossed, or a formula or a condition does not fit
     *                           the set
     */
    public function __construct(array $fields = [], array $relations = [])
    {
        if (\count($fields) > self::MAX_FIELDS) {
            throw InvalidDefinition::because(\sprintf('A field set has at most %d fields.', self::MAX_FIELDS));
        }

        if (\count($relations) > self::MAX_RELATIONS) {
            throw InvalidDefinition::because(\sprintf('A field set has at most %d relations.', self::MAX_RELATIONS));
        }

        $byKey = [];

        foreach ($fields as $field) {
            if (isset($byKey[$field->key])) {
                throw InvalidDefinition::because(\sprintf('The key "%s" is given twice.', $field->key), $field->key);
            }

            $byKey[$field->key] = $field;
        }

        $byName = [];

        foreach ($relations as $relation) {
            if (isset($byName[$relation->name]) || isset($byKey[$relation->name])) {
                throw InvalidDefinition::because(\sprintf('The name "%s" is given twice among the fields and relations.', $relation->name), $relation->name);
            }

            $byName[$relation->name] = $relation;
        }

        $this->fields = $byKey;
        $this->relations = $byName;

        foreach ($byKey as $field) {
            if ($field->formula instanceof Formula) {
                $this->checkFormula($field, $field->formula);
            }
        }

        $this->formulaOrder = $this->order();
        $showing = [];

        foreach ($byKey as $key => $field) {
            if ($field->shownWhen instanceof Condition) {
                $showing[$key] = $this->checkCondition($field, $field->shownWhen);
            }
        }

        $this->showing = $showing;
        $this->conditionOrder = $this->orderConditions();
    }

    public function has(string $key): bool
    {
        return isset($this->fields[$key]);
    }

    /**
     * @throws InvalidInput when the set has no such field
     */
    public function field(string $key): Field
    {
        return $this->fields[$key] ?? throw InvalidInput::because(\sprintf('The field set has no field "%s".', $key));
    }

    /**
     * The same set with no field required: to read back what a record holds when a value is missing.
     */
    public function optional(): self
    {
        return new self(array_values(array_map(static fn (Field $field): Field => $field->optional(), $this->fields)), array_values($this->relations));
    }

    /**
     * The fields that a later version of the application removes, in display order.
     *
     * @return list<Field>
     */
    public function deprecated(): array
    {
        return array_values(array_filter($this->fields, static fn (Field $field): bool => $field->isDeprecated()));
    }

    /**
     * Whether a field is shown, given the value of the field its condition reads.
     *
     * @param array<string, int|string|bool|list<string>|null> $values the values read so far, by key, `null` for a field
     *                                                                 that is hidden itself
     *
     * @internal the validator tells what is shown: Record::isShown() and Validation::$hidden
     */
    public function shows(string $key, array $values): bool
    {
        $condition = $this->fields[$key]->shownWhen;

        if (!$condition instanceof Condition) {
            return true;
        }

        $value = $values[$condition->field] ?? null;

        if (\is_array($value)) {
            return [] !== array_intersect($value, $this->showing[$key]);
        }

        return \in_array($value, $this->showing[$key], true);
    }

    /**
     * A field set with these fields added after its own.
     *
     * @throws InvalidDefinition
     */
    public function with(Field ...$fields): self
    {
        return new self([...array_values($this->fields), ...array_values($fields)], array_values($this->relations));
    }

    /**
     * A field set with this relation added to its own.
     *
     * @throws InvalidDefinition
     */
    public function withRelation(Relation $relation): self
    {
        return new self(array_values($this->fields), [...array_values($this->relations), $relation]);
    }

    private function checkFormula(Field $field, Formula $formula): void
    {
        $read = [];

        foreach ($formula->fields as $key) {
            $source = $this->fields[$key] ?? throw InvalidDefinition::because(\sprintf('The formula reads "%s", which the field set does not have.', $key), $field->key);
            $read[] = $this->readable($field, $source, $key);
        }

        foreach ($formula->aggregates as ['relation' => $name, 'field' => $key]) {
            $relation = $this->relations[$name] ?? throw InvalidDefinition::because(\sprintf('The formula aggregates "%s", which the field set does not relate.', $name), $field->key);

            if (null === $key) {
                continue;
            }

            $source = $relation->target->fields[$key] ?? throw InvalidDefinition::because(\sprintf('The formula aggregates "%s.%s", which the related field set does not have.', $name, $key), $field->key);

            if (!$source->type->isNumeric()) {
                throw InvalidDefinition::because(\sprintf('The formula aggregates "%s.%s", which is not a number.', $name, $key), $field->key);
            }

            $read[] = $this->readable($field, $source, $name.'.'.$key);
        }

        $this->checkExposure($field, $read);
    }

    private function readable(Field $formula, Field $source, string $name): Field
    {
        if (!$source->type->isReadableByFormulas()) {
            throw InvalidDefinition::because(\sprintf('The formula reads "%s", a %s field: a formula reads numbers and booleans.', $name, $source->type->value), $formula->key);
        }

        if (Visibility::Secret === $source->visibility) {
            throw InvalidDefinition::because(\sprintf('The formula reads "%s", a secret field: a formula never reads one.', $name), $formula->key);
        }

        return $source;
    }

    /**
     * A formula shows what it reads: every field it reads that is not public must be seen by the same people, and the
     * formula is seen by them only.
     *
     * @param list<Field> $read
     */
    private function checkExposure(Field $formula, array $read): void
    {
        $audience = null;

        foreach ($read as $source) {
            if (Visibility::Public === $source->visibility) {
                continue;
            }

            $signature = $source->visibility->value.':'.$source->permission;

            if (null !== $audience && $audience !== $signature) {
                throw InvalidDefinition::because('The formula reads fields seen by different people: it could show one of them to people who may not see it.', $formula->key);
            }

            $audience = $signature;
        }

        if (null !== $audience && $audience !== $formula->visibility->value.':'.$formula->permission) {
            throw InvalidDefinition::because(\sprintf('The formula reads a field that is %s: it must be so too, with the same permission.', strtok($audience, ':')), $formula->key);
        }
    }

    /**
     * The values of a condition, read as the type of the field it depends on.
     *
     * @return list<int|string|bool>
     */
    private function checkCondition(Field $field, Condition $condition): array
    {
        $source = $this->fields[$condition->field] ?? throw InvalidDefinition::because(\sprintf('The condition reads "%s", which the field set does not have.', $condition->field), $field->key);

        if (FieldType::Formula === $source->type || Visibility::Secret === $source->visibility) {
            throw InvalidDefinition::because(\sprintf('The condition reads "%s": a condition never reads a formula nor a secret field.', $condition->field), $field->key);
        }

        // Showing the field tells the value it depends on.
        $sameAudience = $source->visibility === $field->visibility && $source->permission === $field->permission;
        $staffOnly = Visibility::Internal === $source->visibility && Visibility::Secret === $field->visibility;

        if (Visibility::Public !== $source->visibility && !$sameAudience && !$staffOnly) {
            throw InvalidDefinition::because(\sprintf('The condition reads "%s", which is %s: the field must be so too, with the same permission.', $condition->field, $source->visibility->value), $field->key);
        }

        return array_map(static fn (int|float|string|bool $value): int|string|bool => self::conditionValue($field, $source, $value), $condition->values);
    }

    private static function conditionValue(Field $field, Field $source, int|float|string|bool $value): int|string|bool
    {
        if (FieldType::MultiChoice === $source->type) {
            $read = \in_array($value, $source->choices, true) ? $value : null;
        } else {
            [$read] = Normalizer::normalize($source, $value);
        }

        if (\is_int($read) || \is_string($read) || \is_bool($read)) {
            return $read;
        }

        throw InvalidDefinition::because(\sprintf('The condition waits for a value that "%s" does not accept.', $source->key), $field->key);
    }

    /**
     * @return list<string>
     */
    private function orderConditions(): array
    {
        $ordered = [];

        foreach (array_keys($this->fields) as $key) {
            $path = [];

            for ($next = $key; null !== $next && !isset($ordered[$next]); $next = $this->fields[$next]->shownWhen?->field) {
                if (isset($path[$next])) {
                    throw InvalidDefinition::because(\sprintf('The condition depends on itself: %s.', implode(' → ', [...array_keys($path), $next])), $key);
                }

                $path[$next] = true;
            }

            $ordered += array_reverse($path);
        }

        return array_keys($ordered);
    }

    /**
     * @return list<string>
     */
    private function order(): array
    {
        $order = [];
        $state = [];

        foreach ($this->fields as $key => $field) {
            if ($field->formula instanceof Formula) {
                $this->visit($key, $state, $order, []);
            }
        }

        return $order;
    }

    /**
     * @param array<string, bool> $state true once ordered, false while being visited
     * @param list<string>        $order
     * @param list<string>        $path
     */
    private function visit(string $key, array &$state, array &$order, array $path): void
    {
        if (true === ($state[$key] ?? null)) {
            return;
        }

        if (false === ($state[$key] ?? null)) {
            throw InvalidDefinition::because(\sprintf('The formula depends on itself: %s.', implode(' → ', [...$path, $key])), $path[0] ?? $key);
        }

        $state[$key] = false;
        $formula = $this->fields[$key]->formula;

        foreach ($formula instanceof Formula ? $formula->fields : [] as $read) {
            if ($this->fields[$read]->formula instanceof Formula) {
                $this->visit($read, $state, $order, [...$path, $key]);
            }
        }

        $state[$key] = true;
        $order[] = $key;
    }
}
