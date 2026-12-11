<?php

declare(strict_types=1);

namespace Phil\Assessment\Format;

use Phil\Assessment\Exception\InvalidDocument;
use Phil\Assessment\Question\Choice;
use Phil\Assessment\Score\Decimal;
use Throwable;

/**
 * The reader of the fields of a decoded document: each accessor returns the field of the expected type or throws an
 * InvalidDocument that names its path, never its value.
 *
 * @internal
 */
final readonly class Fields
{
    /**
     * @param array<array-key, mixed> $data
     */
    public function __construct(
        private array $data,
        private string $path,
    ) {
    }

    public static function of(mixed $data, string $path): self
    {
        if (!\is_array($data)) {
            throw InvalidDocument::at($path, 'must be an object');
        }

        return new self($data, $path);
    }

    public function has(string $key): bool
    {
        return isset($this->data[$key]);
    }

    public function string(string $key): string
    {
        $value = $this->data[$key] ?? null;

        if (!\is_string($value)) {
            throw InvalidDocument::at($this->path.'.'.$key, 'must be a string');
        }

        return $value;
    }

    public function optionalString(string $key, string $default = ''): string
    {
        return $this->has($key) ? $this->string($key) : $default;
    }

    public function nullableString(string $key): ?string
    {
        return $this->has($key) ? $this->string($key) : null;
    }

    public function int(string $key): int
    {
        $value = $this->data[$key] ?? null;

        if (!\is_int($value)) {
            throw InvalidDocument::at($this->path.'.'.$key, 'must be a whole number');
        }

        return $value;
    }

    public function optionalInt(string $key, int $default): int
    {
        return $this->has($key) ? $this->int($key) : $default;
    }

    public function nullableInt(string $key): ?int
    {
        return $this->has($key) ? $this->int($key) : null;
    }

    public function requiredBool(string $key): bool
    {
        $value = $this->data[$key] ?? null;

        if (!\is_bool($value)) {
            throw InvalidDocument::at($this->path.'.'.$key, 'must be true or false');
        }

        return $value;
    }

    public function bool(string $key, bool $default = false): bool
    {
        if (!$this->has($key)) {
            return $default;
        }

        $value = $this->data[$key];

        if (!\is_bool($value)) {
            throw InvalidDocument::at($this->path.'.'.$key, 'must be true or false');
        }

        return $value;
    }

    public function decimal(string $key): Decimal
    {
        $text = $this->string($key);

        try {
            return Decimal::of($text);
        } catch (Throwable) {
            throw InvalidDocument::at($this->path.'.'.$key, 'must be a decimal written as a string, such as "1.5"');
        }
    }

    public function nullableDecimal(string $key): ?Decimal
    {
        return $this->has($key) ? $this->decimal($key) : null;
    }

    /**
     * @return list<mixed>
     */
    public function list(string $key, bool $optional = false): array
    {
        if ($optional && !$this->has($key)) {
            return [];
        }

        $value = $this->data[$key] ?? null;

        if (!\is_array($value) || !array_is_list($value)) {
            throw InvalidDocument::at($this->path.'.'.$key, 'must be a list');
        }

        return $value;
    }

    /**
     * @return list<string>
     */
    public function strings(string $key, bool $optional = false): array
    {
        $strings = [];

        foreach ($this->list($key, $optional) as $index => $value) {
            if (!\is_string($value)) {
                throw InvalidDocument::at($this->path.'.'.$key.'['.$index.']', 'must be a string');
            }

            $strings[] = $value;
        }

        return $strings;
    }

    /**
     * @return array<string, mixed>
     */
    public function map(string $key): array
    {
        $value = $this->data[$key] ?? null;

        // A map whose keys are 0, 1, 2… is written as a JSON list: it is read back by its indexes.
        if (!\is_array($value)) {
            throw InvalidDocument::at($this->path.'.'.$key, 'must be an object');
        }

        $map = [];

        foreach ($value as $name => $item) {
            $map[(string) $name] = $item;
        }

        return $map;
    }

    /**
     * @return array<string, string>
     */
    public function stringMap(string $key): array
    {
        $strings = [];

        foreach ($this->map($key) as $name => $value) {
            if (!\is_string($value)) {
                throw InvalidDocument::at($this->path.'.'.$key.'.'.$name, 'must be a string');
            }

            $strings[$name] = $value;
        }

        return $strings;
    }

    /**
     * @return list<Choice>
     */
    public function choices(string $key): array
    {
        $choices = [];

        foreach ($this->list($key) as $index => $item) {
            $fields = self::of($item, $this->path.'.'.$key.'['.$index.']');
            $choices[] = new Choice($fields->string('id'), $fields->string('text'));
        }

        return $choices;
    }

    /**
     * The `answer` field of a try: a string, a list of strings, or strings by key.
     *
     * @return string|list<string>|array<string, string>
     */
    public function rawAnswer(): string|array
    {
        $value = $this->data['answer'] ?? null;

        if (\is_string($value)) {
            return $value;
        }

        if (!\is_array($value)) {
            throw InvalidDocument::at($this->path.'.answer', 'must be a string, a list or an object of strings');
        }

        if (array_is_list($value)) {
            return $this->strings('answer');
        }

        return $this->stringMap('answer');
    }

    public function child(string $key): self
    {
        return self::of($this->data[$key] ?? null, $this->path.'.'.$key);
    }

    public function path(): string
    {
        return $this->path;
    }

    /**
     * @param list<Choice> $choices
     *
     * @return list<array{id: string, text: string}>
     */
    public static function writeChoices(array $choices): array
    {
        return array_map(static fn (Choice $choice): array => ['id' => $choice->id, 'text' => $choice->text], $choices);
    }
}
