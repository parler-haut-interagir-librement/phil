<?php

declare(strict_types=1);

namespace Phil\FieldLayoutBundle\Application;

use Phil\FieldLayout\FieldLayout;
use Phil\FieldLayoutBundle\Application\Contract\ContextProviderInterface;
use Phil\FieldLayoutBundle\Application\Exception\InvalidContext;

/**
 * The values of the context variables a layout declares, for one form: those the form is given first, then those the
 * providers give, then null. Only the variables the layout declares are read; every value is a scalar, null or a list
 * of them, which the conditions read on the server and the browser alike.
 */
final readonly class LayoutContext
{
    /**
     * @param iterable<ContextProviderInterface> $providers
     */
    public function __construct(
        private iterable $providers = [],
    ) {
    }

    /**
     * @param array<array-key, mixed> $given the values the form is given, by name
     *
     * @return array<string, bool|float|int|string|list<bool|float|int|string|null>|null>
     *
     * @throws InvalidContext when a value is not readable, or two providers give the same variable
     */
    public function values(FieldLayout $layout, array $given = []): array
    {
        $values = [];
        $asked = [];

        foreach ($layout->context as $name) {
            if (\array_key_exists($name, $given)) {
                $values[$name] = $given[$name];
            } else {
                $asked[] = $name;
            }
        }

        if ([] !== $asked) {
            $provided = [];

            foreach ($this->providers as $provider) {
                foreach ($provider->values($asked) as $name => $value) {
                    if (\array_key_exists($name, $provided)) {
                        throw InvalidContext::providedTwice($name);
                    }

                    $provided[$name] = $value;
                }
            }

            foreach ($asked as $name) {
                $values[$name] = $provided[$name] ?? null;
            }
        }

        $read = [];

        foreach ($layout->context as $name) {
            $read[$name] = $this->readable($name, $values[$name]);
        }

        return $read;
    }

    /**
     * @return bool|float|int|string|list<bool|float|int|string|null>|null
     */
    private function readable(string $name, mixed $value): bool|float|int|string|array|null
    {
        if (null === $value || \is_scalar($value)) {
            return $value;
        }

        if (!\is_array($value) || !array_is_list($value)) {
            throw InvalidContext::notReadable($name, $value);
        }

        foreach ($value as $item) {
            if (null !== $item && !\is_scalar($item)) {
                throw InvalidContext::notReadable($name, $value);
            }
        }

        /** @var list<bool|float|int|string|null> $value */
        return $value;
    }
}
