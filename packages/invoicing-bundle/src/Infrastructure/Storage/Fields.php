<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Infrastructure\Storage;

use Phil\InvoicingBundle\Domain\Exception\InvalidInvoice;

/**
 * The fields of an object of a stored document, each read with the type it must have.
 *
 * @internal
 */
final readonly class Fields
{
    /** @var array<array-key, mixed> */
    private array $data;

    public function __construct(
        mixed $data,
        private string $path,
    ) {
        if (!\is_array($data) || ([] !== $data && array_is_list($data))) {
            throw InvalidInvoice::because(\sprintf('The %s of a stored invoice is not an object.', $path));
        }

        $this->data = $data;
    }

    public function string(string $key): string
    {
        return $this->optionalString($key) ?? throw $this->wrong($key, 'a string');
    }

    public function optionalString(string $key): ?string
    {
        $value = $this->data[$key] ?? null;

        return null === $value || \is_string($value) ? $value : throw $this->wrong($key, 'a string or null');
    }

    public function int(string $key): int
    {
        return $this->optionalInt($key) ?? throw $this->wrong($key, 'an integer');
    }

    public function optionalInt(string $key): ?int
    {
        $value = $this->data[$key] ?? null;

        return null === $value || \is_int($value) ? $value : throw $this->wrong($key, 'an integer or null');
    }

    public function optionalBool(string $key): bool
    {
        $value = $this->data[$key] ?? false;

        return \is_bool($value) ? $value : throw $this->wrong($key, 'a boolean');
    }

    public function fields(string $key): self
    {
        return new self($this->data[$key] ?? null, $this->path.'.'.$key);
    }

    public function optionalFields(string $key): ?self
    {
        return null === ($this->data[$key] ?? null) ? null : $this->fields($key);
    }

    /**
     * @return list<self>
     */
    public function list(string $key): array
    {
        return array_map(fn (mixed $item): self => new self($item, $this->path.'.'.$key), $this->items($key));
    }

    /**
     * @return list<string>
     */
    public function strings(string $key): array
    {
        return array_map(fn (mixed $item): string => \is_string($item) ? $item : throw $this->wrong($key, 'a list of strings'), $this->items($key));
    }

    /**
     * @return list<mixed>
     */
    private function items(string $key): array
    {
        $items = $this->data[$key] ?? null;

        return \is_array($items) && array_is_list($items) ? $items : throw $this->wrong($key, 'a list');
    }

    private function wrong(string $key, string $type): InvalidInvoice
    {
        return InvalidInvoice::because(\sprintf('The %s.%s of a stored invoice is not %s.', $this->path, $key, $type));
    }
}
