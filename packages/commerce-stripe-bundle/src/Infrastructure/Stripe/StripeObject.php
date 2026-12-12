<?php

declare(strict_types=1);

namespace Phil\CommerceStripeBundle\Infrastructure\Stripe;

/**
 * An object of Stripe's API as JSON decoded it, read field by field: a field of another type than asked reads as
 * missing, so that nothing Stripe — or someone posing as it — sends is trusted for its shape.
 */
final readonly class StripeObject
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

    public function bool(string $key): ?bool
    {
        $value = $this->fields[$key] ?? null;

        return \is_bool($value) ? $value : null;
    }

    /**
     * The strings of a list field, such as `payment_method_types`; what is not a string is left out.
     *
     * @return list<string>
     */
    public function strings(string $key): array
    {
        $value = $this->fields[$key] ?? null;

        return \is_array($value) ? array_values(array_filter($value, \is_string(...))) : [];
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
     * The id a field holds, as a string or as the `id` of an expanded object, when it is an id of this prefix.
     */
    public function id(string $key, string $prefix): ?string
    {
        $value = $this->fields[$key] ?? null;
        $value = \is_array($value) ? ($value['id'] ?? null) : $value;

        return \is_string($value) && StripeIds::is($value, $prefix) ? $value : null;
    }

    /**
     * The objects of a list object's `data`.
     *
     * @return list<self>
     */
    public function data(): array
    {
        $data = $this->fields['data'] ?? null;

        if (!\is_array($data)) {
            return [];
        }

        return array_values(array_map(static fn (array $item): self => new self($item), array_filter($data, \is_array(...))));
    }
}
