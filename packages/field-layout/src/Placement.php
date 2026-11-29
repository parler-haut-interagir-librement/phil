<?php

declare(strict_types=1);

namespace Phil\FieldLayout;

use Closure;
use Phil\FieldLayout\Exception\InvalidLayout;
use Phil\FormLogic\Contract\Expression;
use Phil\FormLogic\Exception\InvalidLogic;
use Phil\FormLogic\JsonLogic\JsonLogicReader;
use Phil\FormLogic\Typing\VariableNames;

/**
 * One field placed in a tab: the form field it renders, the handle its value is kept under, its width, the texts shown
 * with it and the conditions under which it is shown and editable.
 *
 * The handle defaults to the field. A field placed twice is placed under two handles, each keeping its own value. The
 * label, instructions, tip and warning belong to this placement only; a null label leaves the field's own.
 */
final readonly class Placement
{
    public const int MAX_LABEL = 255;

    public const int MAX_TEXT = 2000;

    public string $handle;

    public function __construct(
        public string $field,
        ?string $handle = null,
        public Width $width = Width::Full,
        public ?string $label = null,
        public ?string $instructions = null,
        public ?string $tip = null,
        public ?string $warning = null,
        public ?Expression $visibleWhen = null,
        public ?Expression $editableWhen = null,
        public bool $alwaysSave = false,
    ) {
        Names::check($field, 'field');
        $this->handle = Names::check($handle ?? $field, 'handle');
        Names::text($label, self::MAX_LABEL, 'label', $this->handle);
        Names::text($instructions, self::MAX_TEXT, 'instructions', $this->handle);
        Names::text($tip, self::MAX_TEXT, 'tip', $this->handle);
        Names::text($warning, self::MAX_TEXT, 'warning', $this->handle);
    }

    /**
     * The names its conditions read, by their first segment: the handles and context variables they depend on.
     *
     * @return list<string>
     */
    public function reads(): array
    {
        $names = new VariableNames();
        $read = [];

        foreach ([$this->visibleWhen, $this->editableWhen] as $condition) {
            if ($condition instanceof Expression) {
                foreach ($names->of($condition) as $name) {
                    $read[explode('.', $name)[0]] = true;
                }
            }
        }

        return array_keys($read);
    }

    /**
     * The placement as its definition reads it, with only the settings that differ from their defaults.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $definition = array_filter([
            'field' => $this->field,
            'handle' => $this->handle === $this->field ? null : $this->handle,
            'width' => Width::Full === $this->width ? null : $this->width->value,
            'label' => $this->label,
            'instructions' => $this->instructions,
            'tip' => $this->tip,
            'warning' => $this->warning,
        ], static fn (int|string|null $value): bool => null !== $value);

        if ($this->visibleWhen instanceof Expression) {
            $definition['visible_when'] = $this->visibleWhen->jsonLogic();
        }

        if ($this->editableWhen instanceof Expression) {
            $definition['editable_when'] = $this->editableWhen->jsonLogic();
        }

        if ($this->alwaysSave) {
            $definition['always_save'] = true;
        }

        return $definition;
    }

    /**
     * The same placement under the prefix of an imported field set: its handle, and the names its conditions read that
     * are handles of the set, are prefixed; the field and the other names are kept.
     *
     * @param array<string, true> $setHandles
     */
    public function prefixed(string $prefix, array $setHandles, JsonLogicReader $reader = new JsonLogicReader()): self
    {
        $rename = static fn (mixed $name): mixed => \is_string($name) && isset($setHandles[explode('.', $name)[0]]) ? $prefix.$name : $name;

        try {
            return new self(
                $this->field,
                $prefix.$this->handle,
                $this->width,
                $this->label,
                $this->instructions,
                $this->tip,
                $this->warning,
                $this->visibleWhen instanceof Expression ? $reader->parse(self::rename($this->visibleWhen->jsonLogic(), $rename)) : null,
                $this->editableWhen instanceof Expression ? $reader->parse(self::rename($this->editableWhen->jsonLogic(), $rename)) : null,
                $this->alwaysSave,
            );
        } catch (InvalidLogic $invalidLogic) {
            throw InvalidLayout::because(\sprintf('A condition of "%s" cannot be prefixed by "%s": %s', $this->handle, $prefix, $invalidLogic->getMessage()), $prefix.$this->handle, $invalidLogic);
        }
    }

    /**
     * Renames the variables of a rule as the expressions write it: `{"var": name}`, `{"var": [name, default]}`,
     * `{"missing": [names]}` and `{"missing_some": [count, [names]]}`. The default of a variable is a rule of its own;
     * every other text of the rule is a value, kept as it is.
     *
     * @param Closure(mixed): mixed $rename
     */
    private static function rename(mixed $rule, Closure $rename): mixed
    {
        if (!\is_array($rule) || 1 !== \count($rule)) {
            return \is_array($rule) ? array_map(static fn (mixed $item): mixed => self::rename($item, $rename), $rule) : $rule;
        }

        $operator = array_key_first($rule);
        $arguments = $rule[$operator];

        return match ($operator) {
            'var' => ['var' => \is_array($arguments)
                ? array_map(static fn (mixed $argument, int|string $index): mixed => 0 === $index ? $rename($argument) : self::rename($argument, $rename), $arguments, array_keys($arguments))
                : $rename($arguments)],
            'missing', 'missing_some' => [$operator => self::names($arguments, $rename)],
            default => array_map(static fn (mixed $item): mixed => self::rename($item, $rename), $rule),
        };
    }

    /**
     * @param Closure(mixed): mixed $rename
     */
    private static function names(mixed $names, Closure $rename): mixed
    {
        return \is_array($names) ? array_map(static fn (mixed $name): mixed => self::names($name, $rename), $names) : $rename($names);
    }
}
