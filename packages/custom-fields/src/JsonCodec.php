<?php

declare(strict_types=1);

namespace Phil\CustomFields;

use JsonException;
use Phil\CustomFields\Exception\InvalidDefinition;
use Phil\CustomFields\Exception\InvalidEncoding;
use Phil\CustomFields\Exception\InvalidInput;

/**
 * Field sets and kits as versioned JSON, for a settings table, a file or an export between sites.
 *
 * Decoding checks every member and refuses unknown ones, within a size and a depth limit; what it gives is checked as
 * when it was built. Encoding writes every member, defaults included, so that a stored definition reads the same after
 * an upgrade; the members of OPTIONAL_MEMBERS are written only when set, for the versions that do not know them.
 */
final readonly class JsonCodec
{
    public const int VERSION = 1;

    public const int DEFAULT_MAX_BYTES = 4_000_000;

    /** How deep relations nest in a stored field set: a course, its lessons, their steps. */
    public const int MAX_RELATION_DEPTH = 3;

    private const array FIELD_MEMBERS = ['key', 'type', 'label', 'required', 'default', 'choices', 'min', 'max', 'scale', 'formula', 'visibility', 'permission', 'section'];

    private const array OPTIONAL_MEMBERS = ['removedIn', 'shownWhen'];

    private const int FLAGS = \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_PRESERVE_ZERO_FRACTION;

    /**
     * @param int $maxBytes the largest JSON read, from 64 bytes to 64 MB
     */
    public function __construct(
        private int $maxBytes = self::DEFAULT_MAX_BYTES,
    ) {
        if ($maxBytes < 64 || $maxBytes > 64_000_000) {
            throw InvalidInput::because('The codec reads from 64 bytes to 64,000,000 bytes.');
        }
    }

    public function encodeFieldSet(FieldSet $fieldSet): string
    {
        return json_encode(['v' => self::VERSION, ...$this->fieldSetData($fieldSet)], self::FLAGS);
    }

    public function encodeKits(Kits $kits): string
    {
        return json_encode([
            'v' => self::VERSION,
            'kits' => array_map(fn (Kit $kit): array => [
                'name' => $kit->name,
                'label' => $kit->label,
                'categories' => $kit->categories,
                'fields' => array_map($this->fieldData(...), $kit->fields),
            ], array_values($kits->kits)),
        ], self::FLAGS);
    }

    /**
     * @throws InvalidEncoding when the JSON is not a field set of this version
     */
    public function decodeFieldSet(string $json): FieldSet
    {
        $data = $this->object($this->read($json), ['v', 'fields', 'relations'], 'The field set');
        $this->checkVersion($data['v']);

        return $this->fieldSet($data, 0);
    }

    /**
     * @throws InvalidEncoding when the JSON is not a kit list of this version
     */
    public function decodeKits(string $json): Kits
    {
        $data = $this->object($this->read($json), ['v', 'kits'], 'The kit list');
        $this->checkVersion($data['v']);
        $kits = [];

        foreach ($this->list($data['kits'], 'kits') as $item) {
            $kit = $this->object($item, ['name', 'label', 'categories', 'fields'], 'A kit');
            $categories = [];

            foreach ($this->list($kit['categories'], 'categories') as $category) {
                $categories[] = $this->string($category, 'A category');
            }

            $kits[] = $this->build(fn (): Kit => new Kit(
                $this->string($kit['name'], 'A kit name'),
                $this->string($kit['label'], 'A kit label'),
                array_map($this->field(...), $this->list($kit['fields'], 'fields')),
                $categories,
            ));
        }

        return $this->build(static fn (): Kits => new Kits($kits));
    }

    /**
     * @return array{fields: list<array<string, mixed>>, relations: list<array{name: string, fields: array<string, mixed>}>}
     */
    private function fieldSetData(FieldSet $fieldSet): array
    {
        return [
            'fields' => array_map($this->fieldData(...), array_values($fieldSet->fields)),
            'relations' => array_map(fn (Relation $relation): array => [
                'name' => $relation->name,
                'fields' => $this->fieldSetData($relation->target),
            ], array_values($fieldSet->relations)),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function fieldData(Field $field): array
    {
        return [
            'key' => $field->key,
            'type' => $field->type->value,
            'label' => $field->label,
            'required' => $field->required,
            'default' => $field->default,
            'choices' => $field->choices,
            'min' => $field->min,
            'max' => $field->max,
            'scale' => $field->scale,
            'formula' => $field->formula?->source,
            'visibility' => $field->visibility->value,
            'permission' => $field->permission,
            'section' => $field->section,
            ...(null === $field->removedIn ? [] : ['removedIn' => $field->removedIn]),
            ...($field->shownWhen instanceof Condition ? ['shownWhen' => ['field' => $field->shownWhen->field, 'values' => $field->shownWhen->values]] : []),
        ];
    }

    private function read(string $json): mixed
    {
        if (\strlen($json) > $this->maxBytes) {
            throw InvalidEncoding::because(\sprintf('The codec reads at most %d bytes.', $this->maxBytes));
        }

        try {
            return json_decode($json, true, 16, \JSON_THROW_ON_ERROR);
        } catch (JsonException $jsonException) {
            throw InvalidEncoding::because('The definition is not JSON: '.$jsonException->getMessage(), $jsonException);
        }
    }

    private function checkVersion(mixed $version): void
    {
        if (self::VERSION !== $version) {
            throw InvalidEncoding::because(\sprintf('The codec reads version %d of a definition.', self::VERSION));
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    private function fieldSet(array $data, int $depth): FieldSet
    {
        $relations = [];

        foreach ($this->list($data['relations'], 'relations') as $item) {
            if ($depth >= self::MAX_RELATION_DEPTH) {
                throw InvalidEncoding::because(\sprintf('Relations nest at most %d levels.', self::MAX_RELATION_DEPTH));
            }

            $relation = $this->object($item, ['name', 'fields'], 'A relation');
            $target = $this->fieldSet($this->object($relation['fields'], ['fields', 'relations'], 'A related field set'), $depth + 1);
            $relations[] = $this->build(fn (): Relation => new Relation($this->string($relation['name'], 'A relation name'), $target));
        }

        $fields = array_map($this->field(...), $this->list($data['fields'], 'fields'));

        return $this->build(static fn (): FieldSet => new FieldSet($fields, $relations));
    }

    private function field(mixed $item): Field
    {
        $data = $this->object($item, self::FIELD_MEMBERS, 'A field', self::OPTIONAL_MEMBERS);
        $type = FieldType::tryFrom($this->string($data['type'], 'A field type'))
            ?? throw InvalidEncoding::because('A field type is unknown.');
        $visibility = Visibility::tryFrom($this->string($data['visibility'], 'A visibility'))
            ?? throw InvalidEncoding::because('A visibility is unknown.');

        if (!\is_bool($data['required']) || !\is_int($data['scale'])) {
            throw InvalidEncoding::because('A field has a boolean "required" and a whole "scale".');
        }

        $choices = [];

        foreach ($this->list($data['choices'], 'choices') as $choice) {
            $choices[] = $this->string($choice, 'A choice');
        }

        return $this->build(fn (): Field => new Field(
            $this->string($data['key'], 'A key'),
            $type,
            $this->string($data['label'], 'A label'),
            $data['required'],
            $this->scalarOrList($data['default'], 'A default'),
            $choices,
            $this->bound($data['min']),
            $this->bound($data['max']),
            $data['scale'],
            $this->optionalString($data['formula'], 'A formula'),
            $visibility,
            $this->optionalString($data['permission'], 'A permission'),
            $this->optionalString($data['section'], 'A section'),
            $this->optionalString($data['removedIn'] ?? null, 'A version'),
            isset($data['shownWhen']) ? $this->condition($data['shownWhen']) : null,
        ));
    }

    private function condition(mixed $item): Condition
    {
        $data = $this->object($item, ['field', 'values'], 'A condition');
        $values = [];

        foreach ($this->list($data['values'], 'values') as $value) {
            $values[] = \is_scalar($value) ? $value : throw InvalidEncoding::because('A value of a condition is a string, a number or a boolean.');
        }

        return new Condition($this->string($data['field'], 'The field of a condition'), ...$values);
    }

    /**
     * @template T
     *
     * @param callable(): T $builder
     *
     * @return T
     */
    private function build(callable $builder): mixed
    {
        try {
            return $builder();
        } catch (InvalidDefinition $invalidDefinition) {
            throw InvalidEncoding::because('The definition is refused: '.$invalidDefinition->getMessage(), $invalidDefinition);
        }
    }

    /**
     * @param list<string> $members
     * @param list<string> $optional
     *
     * @return array<string, mixed>
     */
    private function object(mixed $value, array $members, string $what, array $optional = []): array
    {
        if (!\is_array($value) || array_is_list($value) && [] !== $value) {
            throw InvalidEncoding::because($what.' is not an object.');
        }

        $keys = array_keys($value);
        sort($keys);
        $expected = [...$members, ...array_intersect($optional, $keys)];
        sort($expected);

        if ($keys !== $expected) {
            throw InvalidEncoding::because(\sprintf('%s has the members %s.', $what, implode(', ', $members)));
        }

        /** @var array<string, mixed> $value */
        return $value;
    }

    /**
     * @return list<mixed>
     */
    private function list(mixed $value, string $what): array
    {
        if (!\is_array($value) || !array_is_list($value)) {
            throw InvalidEncoding::because(\sprintf('"%s" is not a list.', $what));
        }

        return $value;
    }

    private function string(mixed $value, string $what): string
    {
        if (!\is_string($value)) {
            throw InvalidEncoding::because($what.' is not a string.');
        }

        return $value;
    }

    private function optionalString(mixed $value, string $what): ?string
    {
        return null === $value ? null : $this->string($value, $what);
    }

    private function bound(mixed $value): int|float|string|null
    {
        if (null === $value || \is_int($value) || \is_float($value) || \is_string($value)) {
            return $value;
        }

        throw InvalidEncoding::because('A bound is a number, a date or null.');
    }

    /**
     * @return int|float|string|bool|list<mixed>|null
     */
    private function scalarOrList(mixed $value, string $what): int|float|string|bool|array|null
    {
        if (\is_array($value)) {
            return $this->list($value, $what);
        }

        // What json_decode() gives besides an array is a scalar or null.
        /** @var int|float|string|bool|null $value */
        return $value;
    }
}
