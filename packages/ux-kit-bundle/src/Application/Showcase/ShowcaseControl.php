<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Application\Showcase;

/**
 * A prop of an example and the value it has there.
 */
final readonly class ShowcaseControl
{
    public function __construct(
        public ShowcaseProp $prop,
        public string|int|bool|null $value,
    ) {
    }

    /**
     * The value as a form sends it.
     */
    public function text(): string
    {
        return false === $this->value ? '0' : (string) $this->value;
    }

    /**
     * The attribute that gives the value, `variant="danger"` or `:loading="true"`.
     */
    public function attribute(): string
    {
        return \is_string($this->value)
            ? \sprintf('%s="%s"', $this->prop->name, $this->value)
            : \sprintf(':%s="%s"', $this->prop->name, json_encode($this->value, \JSON_THROW_ON_ERROR));
    }

    /**
     * The same, or nothing for the default value, which nobody writes.
     */
    public function shortAttribute(): string
    {
        return $this->value === $this->prop->default ? '' : $this->attribute();
    }

    /**
     * What the `controls` prop of the Playground recipe takes.
     *
     * @return array{name: string, type: string, values: list<string>, value: string|bool}
     */
    public function toPlayground(): array
    {
        return [
            'name' => $this->prop->name,
            'type' => \is_bool($this->value) ? 'bool' : 'choice',
            'values' => array_map(fn (string|int|bool|null $choice): string => new self($this->prop, $choice)->text(), $this->prop->choices()),
            'value' => \is_bool($this->value) ? $this->value : $this->text(),
        ];
    }
}
