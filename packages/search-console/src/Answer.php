<?php

declare(strict_types=1);

namespace Phil\SearchConsole;

use DateTimeImmutable;
use JsonException;
use Phil\SearchConsole\Exception\UnreadableAnswer;

/**
 * The fields of a JSON answer, each read with its type, or `UnreadableAnswer` naming the field: an answer Google
 * changes, or one that is not Google's, never gives a value of the wrong type.
 *
 * @internal
 */
final readonly class Answer
{
    /**
     * @param array<array-key, mixed> $fields
     */
    private function __construct(
        public string $endpoint,
        public array $fields,
    ) {
    }

    /**
     * @throws UnreadableAnswer when the body is no JSON object
     */
    public static function decode(string $endpoint, string $body): self
    {
        try {
            $fields = json_decode($body, true, 32, \JSON_THROW_ON_ERROR | \JSON_BIGINT_AS_STRING);
        } catch (JsonException $jsonException) {
            throw UnreadableAnswer::at($endpoint, 'it is not JSON', $jsonException);
        }

        if (!\is_array($fields) || array_is_list($fields) && [] !== $fields) {
            throw UnreadableAnswer::at($endpoint, 'it is not a JSON object');
        }

        return new self($endpoint, $fields);
    }

    public function string(string $field): string
    {
        $value = $this->fields[$field] ?? null;

        if (!\is_string($value)) {
            throw UnreadableAnswer::at($this->endpoint, \sprintf('"%s" is not text', $field));
        }

        return $value;
    }

    public function optionalString(string $field): ?string
    {
        return null === ($this->fields[$field] ?? null) ? null : $this->string($field);
    }

    public function number(string $field): float
    {
        $value = $this->fields[$field] ?? null;

        if (!\is_int($value) && !\is_float($value)) {
            throw UnreadableAnswer::at($this->endpoint, \sprintf('"%s" is not a number', $field));
        }

        return (float) $value;
    }

    /**
     * A count, which Google writes as a number or, for 64-bit ones, as text of digits.
     */
    public function count(string $field): int
    {
        $value = $this->fields[$field] ?? 0;

        if (\is_string($value) && 1 === preg_match('/^\d{1,18}$/D', $value)) {
            return (int) $value;
        }

        if (\is_int($value) && $value >= 0) {
            return $value;
        }

        if (\is_float($value) && $value >= 0 && $value < 1e18 && (float) (int) $value === $value) {
            return (int) $value;
        }

        throw UnreadableAnswer::at($this->endpoint, \sprintf('"%s" is not a count', $field));
    }

    public function optionalCount(string $field): ?int
    {
        return null === ($this->fields[$field] ?? null) ? null : $this->count($field);
    }

    public function flag(string $field): bool
    {
        $value = $this->fields[$field] ?? false;

        if (!\is_bool($value)) {
            throw UnreadableAnswer::at($this->endpoint, \sprintf('"%s" is not true or false', $field));
        }

        return $value;
    }

    /**
     * An instant written in RFC 3339, as Google writes them.
     */
    public function optionalInstant(string $field): ?DateTimeImmutable
    {
        $value = $this->optionalString($field);

        if (null === $value) {
            return null;
        }

        if (1 !== preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,9})?(?:Z|[+-]\d{2}:\d{2})$/D', $value)) {
            throw UnreadableAnswer::at($this->endpoint, \sprintf('"%s" is not an RFC 3339 instant', $field));
        }

        $instant = date_create_immutable($value);

        if (false === $instant) {
            throw UnreadableAnswer::at($this->endpoint, \sprintf('"%s" is not an RFC 3339 instant', $field));
        }

        return $instant;
    }

    /**
     * The objects of a list field, each its own answer; an absent field is an empty list.
     *
     * @return list<self>
     */
    public function objects(string $field): array
    {
        $objects = [];

        foreach ($this->list($field) as $value) {
            if (!\is_array($value) || array_is_list($value) && [] !== $value) {
                throw UnreadableAnswer::at($this->endpoint, \sprintf('"%s" holds a value that is not an object', $field));
            }

            $objects[] = new self($this->endpoint, $value);
        }

        return $objects;
    }

    /**
     * The text of a list field; an absent field is an empty list.
     *
     * @return list<string>
     */
    public function strings(string $field): array
    {
        $strings = [];

        foreach ($this->list($field) as $value) {
            if (!\is_string($value)) {
                throw UnreadableAnswer::at($this->endpoint, \sprintf('"%s" holds a value that is not text', $field));
            }

            $strings[] = $value;
        }

        return $strings;
    }

    /**
     * An object field, an empty one when it is absent.
     */
    public function object(string $field): self
    {
        $value = $this->fields[$field] ?? [];

        if (!\is_array($value) || array_is_list($value) && [] !== $value) {
            throw UnreadableAnswer::at($this->endpoint, \sprintf('"%s" is not an object', $field));
        }

        return new self($this->endpoint, $value);
    }

    /**
     * @return list<mixed>
     */
    private function list(string $field): array
    {
        $value = $this->fields[$field] ?? [];

        if (!\is_array($value) || !array_is_list($value)) {
            throw UnreadableAnswer::at($this->endpoint, \sprintf('"%s" is not a list', $field));
        }

        return $value;
    }
}
