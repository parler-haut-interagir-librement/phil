<?php

declare(strict_types=1);

namespace Phil\CustomFields;

use Phil\CustomFields\Exception\InvalidDefinition;
use Phil\CustomFields\Exception\InvalidInput;

/**
 * Every kit of an application, in the order their fields are shown, and the field set of one record built from them.
 */
final readonly class Kits
{
    public const int MAX_KITS = 200;

    /** @var array<string, Kit> the kits, by name, in order */
    public array $kits;

    /**
     * @param list<Kit> $kits
     *
     * @throws InvalidDefinition when a name is given twice or there are too many kits
     */
    public function __construct(array $kits = [])
    {
        if (\count($kits) > self::MAX_KITS) {
            throw InvalidDefinition::because(\sprintf('An application has at most %d kits.', self::MAX_KITS));
        }

        $byName = [];

        foreach ($kits as $kit) {
            if (isset($byName[$kit->name])) {
                throw InvalidDefinition::because(\sprintf('The kit "%s" is given twice.', $kit->name), null, $kit->name);
            }

            $byName[$kit->name] = $kit;
        }

        $this->kits = $byName;
    }

    /**
     * @throws InvalidInput when there is no such kit
     */
    public function kit(string $name): Kit
    {
        return $this->kits[$name] ?? throw InvalidInput::because(\sprintf('There is no kit "%s".', $name));
    }

    /**
     * The kits that apply automatically to a record of these categories, in order.
     *
     * @param list<string> $categories the record's category and the categories above it
     *
     * @return list<Kit>
     */
    public function applying(array $categories): array
    {
        return array_values(array_filter($this->kits, static fn (Kit $kit): bool => $kit->appliesTo($categories)));
    }

    /**
     * The field set of one record: its own fields first, then those of the kits that apply to its categories or were
     * chosen for it, each kit once and in the order of this list.
     *
     * @param list<string>   $categories the record's category and the categories above it
     * @param list<Field>    $fields     the fields every record of the kind has
     * @param list<string>   $chosen     the names of the kits chosen for this record
     * @param list<Relation> $relations  the relations its formulas aggregate
     *
     * @throws InvalidDefinition when two kits, or a kit and the record, bring the same key, or a formula does not fit
     * @throws InvalidInput      when a chosen kit does not exist
     */
    public function fieldSet(array $categories, array $fields = [], array $chosen = [], array $relations = []): FieldSet
    {
        foreach ($chosen as $name) {
            $this->kit($name);
        }

        $owners = [];

        foreach ($fields as $field) {
            $owners[$field->key] = null;
        }

        foreach ($this->kits as $kit) {
            if (!$kit->appliesTo($categories) && !\in_array($kit->name, $chosen, true)) {
                continue;
            }

            foreach ($kit->fields as $field) {
                if (\array_key_exists($field->key, $owners)) {
                    $owner = $owners[$field->key];

                    throw InvalidDefinition::because(null === $owner ? \sprintf('The kit "%s" brings "%s", a field the record already has.', $kit->name, $field->key) : \sprintf('The kits "%s" and "%s" both bring "%s".', $owner, $kit->name, $field->key), $field->key, $kit->name);
                }

                $owners[$field->key] = $kit->name;
                $fields[] = $field;
            }
        }

        return new FieldSet($fields, $relations);
    }
}
