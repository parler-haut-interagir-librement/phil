<?php

declare(strict_types=1);

namespace Phil\JsonCanvas;

use BackedEnum;
use Phil\JsonCanvas\Exception\InvalidCanvas;
use stdClass;

/**
 * The fields of one JSON object of a canvas, read with the path that an error names.
 *
 * @internal
 */
final readonly class Fields
{
    /**
     * @param array<int|string, mixed> $values
     */
    private function __construct(
        private array $values,
        public string $path,
    ) {
    }

    /**
     * An object decoded as stdClass or as an array with keys; an empty array stands for `{}`.
     */
    public static function of(mixed $data, string $path): self
    {
        if ($data instanceof stdClass) {
            return new self(get_object_vars($data), $path);
        }

        if (\is_array($data) && ([] === $data || !array_is_list($data))) {
            return new self($data, $path);
        }

        throw InvalidCanvas::at($path, 'an object is expected');
    }

    private function at(string $key): string
    {
        return '' === $this->path ? $key : $this->path.'.'.$key;
    }

    public function string(string $key): string
    {
        $value = $this->values[$key] ?? throw InvalidCanvas::at($this->at($key), 'the field is required');

        return \is_string($value) ? $value : throw InvalidCanvas::at($this->at($key), 'a string is expected');
    }

    public function optionalString(string $key): ?string
    {
        return null === ($this->values[$key] ?? null) ? null : $this->string($key);
    }

    /**
     * JSON Canvas positions and sizes are integers; 10.0 is read as 10, 10.5 is refused.
     */
    public function integer(string $key): int
    {
        $value = $this->values[$key] ?? throw InvalidCanvas::at($this->at($key), 'the field is required');

        if (\is_int($value)) {
            return $value;
        }

        // Beyond 2^53 a float no longer holds every integer: what it reads may not be what was written.
        if (\is_float($value) && abs($value) <= 2 ** 53 && (float) (int) $value === $value) {
            return (int) $value;
        }

        throw InvalidCanvas::at($this->at($key), 'an integer is expected');
    }

    /**
     * @template T of BackedEnum
     *
     * @param class-string<T> $enum
     *
     * @return T|null
     */
    public function optionalEnum(string $key, string $enum): ?BackedEnum
    {
        $value = $this->optionalString($key);

        if (null === $value) {
            return null;
        }

        return $enum::tryFrom($value) ?? throw InvalidCanvas::at($this->at($key), \sprintf('"%s" is not a known value', $value));
    }

    public function optionalColor(string $key): ?Color
    {
        $value = $this->optionalString($key);

        try {
            return null === $value ? null : Color::fromString($value);
        } catch (InvalidCanvas) {
            throw InvalidCanvas::at($this->at($key), 'a preset from "1" to "6" or a hex color such as "#ff0000" is expected');
        }
    }

    /**
     * @return list<mixed>
     */
    public function optionalList(string $key): array
    {
        $value = $this->values[$key] ?? [];

        return \is_array($value) && array_is_list($value) ? $value : throw InvalidCanvas::at($this->at($key), 'an array is expected');
    }

    /**
     * The fields this version of the format does not define, kept to be written back.
     *
     * @param list<string> $known
     *
     * @return array<int|string, mixed>
     */
    public function extra(array $known): array
    {
        return array_diff_key($this->values, array_flip($known));
    }
}
