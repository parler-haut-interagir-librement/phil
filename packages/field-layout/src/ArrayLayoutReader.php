<?php

declare(strict_types=1);

namespace Phil\FieldLayout;

use Phil\FieldLayout\Exception\InvalidLayout;
use Phil\FormLogic\Contract\Expression;
use Phil\FormLogic\Exception\InvalidLogic;
use Phil\FormLogic\JsonLogic\JsonLogicReader;

/**
 * Reads a layout from its definition as arrays, as a YAML or JSON file or a PHP array gives it, and refuses any key it
 * does not know.
 *
 * ```yaml
 * context: [is_staff]
 * sets:
 *   address:
 *     - { field: street }
 *     - { field: city, width: 2 }
 * tabs:
 *   - name: general
 *     label: General
 *     fields:
 *       - { field: title, label: Course title, tip: Shown in the catalogue. }
 *       - { field: price, width: 2, editable_when: { var: is_staff } }
 *       - { import: address, prefix: billing_ }
 * ```
 *
 * The conditions, `visible_when` and `editable_when`, are rules of the JsonLogic subset of phil/form-logic, bounded as
 * it bounds them.
 */
final readonly class ArrayLayoutReader
{
    private const array LAYOUT_KEYS = ['context', 'sets', 'tabs'];

    private const array TAB_KEYS = ['name', 'label', 'fields'];

    private const array PLACEMENT_KEYS = ['field', 'handle', 'width', 'label', 'instructions', 'tip', 'warning', 'visible_when', 'editable_when', 'always_save'];

    public function __construct(private JsonLogicReader $logic = new JsonLogicReader())
    {
    }

    /**
     * @param array<array-key, mixed> $definition
     */
    public function read(array $definition): FieldLayout
    {
        $this->keys($definition, self::LAYOUT_KEYS, 'A layout');
        $sets = [];

        foreach ($this->map($definition['sets'] ?? [], 'The sets of a layout are field sets by name.') as $name => $placements) {
            $sets[$name] = new FieldSet($name, array_map($this->placement(...), $this->list($placements, \sprintf('The field set "%s" is a list of placements.', $name))));
        }

        $tabs = [];
        $count = 0;

        foreach ($this->list($definition['tabs'] ?? null, 'The tabs of a layout are a list.', FieldLayout::MAX_TABS) as $tab) {
            $tab = $this->map($tab, 'A tab is a name, a label and its fields.');
            $this->keys($tab, self::TAB_KEYS, 'A tab');
            $name = $this->string($tab['name'] ?? null, 'A tab is named by a text.');
            $placements = [];

            foreach ($this->list($tab['fields'] ?? null, \sprintf('The fields of the tab "%s" are a list.', $name)) as $item) {
                $item = $this->map($item, \sprintf('A field of the tab "%s" is a placement or an import.', $name));
                $read = \array_key_exists('import', $item) ? $this->import($item, $sets) : [$this->placement($item)];
                $count += \count($read);

                if ($count > FieldLayout::MAX_PLACEMENTS) {
                    throw InvalidLayout::because(\sprintf('A layout places at most %d fields.', FieldLayout::MAX_PLACEMENTS));
                }

                array_push($placements, ...$read);
            }

            $tabs[] = new Tab($name, $this->string($tab['label'] ?? null, \sprintf('The tab "%s" has a label, as a text.', $name)), $placements);
        }

        $context = [];

        foreach ($this->list($definition['context'] ?? [], 'The context of a layout is a list of names.', FieldLayout::MAX_CONTEXT) as $name) {
            $context[] = $this->string($name, 'A context variable is named by a text.');
        }

        return new FieldLayout($tabs, $context);
    }

    /**
     * @param array<array-key, mixed> $item
     * @param array<string, FieldSet> $sets
     *
     * @return list<Placement>
     */
    private function import(array $item, array $sets): array
    {
        $this->keys($item, ['import', 'prefix'], 'An import');
        $name = $this->string($item['import'], 'An import names its field set by a text.');
        $set = $sets[$name] ?? throw InvalidLayout::because(\sprintf('The field set "%s" is imported, which the layout does not declare.', mb_substr($name, 0, 80)));

        return $set->import($this->string($item['prefix'] ?? null, \sprintf('The import of "%s" has a prefix, as a text.', $name)));
    }

    private function placement(mixed $item): Placement
    {
        $item = $this->map($item, 'A placement is a field and its settings.');
        $this->keys($item, self::PLACEMENT_KEYS, 'A placement');
        $field = $this->string($item['field'] ?? null, 'A placement names its field by a text.');
        $width = $item['width'] ?? Width::Full->value;

        return new Placement(
            $field,
            $this->optional($item, 'handle', $field),
            (\is_int($width) ? Width::tryFrom($width) : null) ?? throw InvalidLayout::because(\sprintf('The width of "%s" is 1 to 4 quarters.', $field), $field),
            $this->optional($item, 'label', $field),
            $this->optional($item, 'instructions', $field),
            $this->optional($item, 'tip', $field),
            $this->optional($item, 'warning', $field),
            $this->condition($item, 'visible_when', $field),
            $this->condition($item, 'editable_when', $field),
            \is_bool($always = $item['always_save'] ?? false) ? $always : throw InvalidLayout::because(\sprintf('The always_save of "%s" is true or false.', $field), $field),
        );
    }

    /**
     * @param array<array-key, mixed> $item
     */
    private function condition(array $item, string $key, string $field): ?Expression
    {
        if (!\array_key_exists($key, $item)) {
            return null;
        }

        try {
            return $this->logic->parse($item[$key]);
        } catch (InvalidLogic $invalidLogic) {
            throw InvalidLayout::because(\sprintf('The %s of "%s" is not a rule: %s', $key, $field, $invalidLogic->getMessage()), $field, $invalidLogic);
        }
    }

    /**
     * @param array<array-key, mixed> $item
     */
    private function optional(array $item, string $key, string $field): ?string
    {
        $value = $item[$key] ?? null;

        if (null !== $value && !\is_string($value)) {
            throw InvalidLayout::because(\sprintf('The %s of "%s" is a text.', $key, $field), $field);
        }

        return $value;
    }

    /**
     * @param array<array-key, mixed> $map
     * @param list<string>            $allowed
     */
    private function keys(array $map, array $allowed, string $what): void
    {
        $unknown = array_key_first(array_diff_key($map, array_flip($allowed)));

        if (null !== $unknown) {
            throw InvalidLayout::because(\sprintf('%s takes the keys %s; "%s" is not one.', $what, implode(', ', $allowed), mb_substr((string) $unknown, 0, 40)));
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function map(mixed $value, string $reason): array
    {
        if (!\is_array($value)) {
            throw InvalidLayout::because($reason);
        }

        foreach (array_keys($value) as $key) {
            if (!\is_string($key)) {
                throw InvalidLayout::because($reason);
            }
        }

        /** @var array<string, mixed> $value */
        return $value;
    }

    /**
     * @return list<mixed>
     */
    private function list(mixed $value, string $reason, int $max = FieldLayout::MAX_PLACEMENTS): array
    {
        if (!\is_array($value) || !array_is_list($value) || \count($value) > $max) {
            throw InvalidLayout::because($reason);
        }

        return $value;
    }

    private function string(mixed $value, string $reason): string
    {
        return \is_string($value) ? $value : throw InvalidLayout::because($reason);
    }
}
