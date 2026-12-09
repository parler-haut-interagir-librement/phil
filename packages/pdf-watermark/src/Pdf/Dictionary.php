<?php

declare(strict_types=1);

namespace Phil\PdfWatermark\Pdf;

/**
 * A PDF dictionary, keyed by decoded names. Values are PHP values: `null`, `bool`, `int`, `float`, a `string` for a PDF
 * string, `Name`, `Reference`, a list for an array, or another `Dictionary`.
 *
 * @internal
 */
final readonly class Dictionary
{
    /**
     * @param array<array-key, mixed> $entries keys a name of digits only becomes an integer key, as PHP makes it
     */
    public function __construct(
        public array $entries = [],
    ) {
    }

    public function get(string $key): mixed
    {
        return $this->entries[$key] ?? null;
    }

    public function has(string $key): bool
    {
        return \array_key_exists($key, $this->entries);
    }

    public function with(string $key, mixed $value): self
    {
        $entries = $this->entries;
        $entries[$key] = $value;

        return new self($entries);
    }

    /**
     * Whether the entry is the name given.
     */
    public function is(string $key, string $name): bool
    {
        $value = $this->get($key);

        return $value instanceof Name && $name === $value->value;
    }
}
