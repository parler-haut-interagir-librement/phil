<?php

declare(strict_types=1);

namespace Phil\CustomFields;

use Phil\CustomFields\Exception\InvalidDefinition;
use Phil\CustomFields\Exception\InvalidInput;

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

    /**
     * @param list<Field>    $fields
     * @param list<Relation> $relations
     *
     * @throws InvalidDefinition when a key is given twice, a limit is crossed or a formula does not fit the set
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
