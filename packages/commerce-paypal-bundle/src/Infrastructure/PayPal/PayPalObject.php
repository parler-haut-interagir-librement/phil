<?php

declare(strict_types=1);

namespace Phil\CommercePaypalBundle\Infrastructure\PayPal;

/**
 * An object of PayPal's API as JSON decoded it, read field by field: a field of another type than asked reads as
 * missing, so that nothing PayPal — or someone posing as it — sends is trusted for its shape.
 */
final readonly class PayPalObject
{
    /**
     * @param array<array-key, mixed> $fields
     */
    public function __construct(
        private array $fields = [],
    ) {
    }

    public function string(string $key): ?string
    {
        $value = $this->fields[$key] ?? null;

        return \is_string($value) ? $value : null;
    }

    public function int(string $key): ?int
    {
        $value = $this->fields[$key] ?? null;

        return \is_int($value) ? $value : null;
    }

    /**
     * The id a field holds, when it is a PayPal id.
     */
    public function id(string $key): ?string
    {
        $value = $this->string($key);

        return null !== $value && PayPalIds::is($value) ? $value : null;
    }

    /**
     * The object a field holds; an empty object when it holds none.
     */
    public function object(string $key): self
    {
        $value = $this->fields[$key] ?? null;

        return new self(\is_array($value) ? $value : []);
    }

    /**
     * The objects of a list field, such as `purchase_units` or `links`; what is not an object is left out.
     *
     * @return list<self>
     */
    public function list(string $key): array
    {
        $value = $this->fields[$key] ?? null;

        if (!\is_array($value)) {
            return [];
        }

        return array_values(array_map(static fn (array $item): self => new self($item), array_filter($value, \is_array(...))));
    }

    /**
     * The `href` of the first link of this relation in the object's `links`, as PayPal's HATEOAS links give them.
     */
    public function link(string $relation): ?string
    {
        foreach ($this->list('links') as $link) {
            if ($relation === $link->string('rel')) {
                return $link->string('href');
            }
        }

        return null;
    }
}
