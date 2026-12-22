<?php

declare(strict_types=1);

namespace Phil\Bench\Worker;

use JsonException;
use Phil\Bench\Attribute\WorkerMode;
use Phil\Bench\Exception\WorkerFailed;
use Phil\Bench\Measurement;
use Phil\Bench\Variant;

/**
 * What IsolatedWorker and its process write to each other, as JSON.
 *
 * @internal
 */
final readonly class Message
{
    /**
     * @param array<array-key, mixed> $fields
     */
    private function __construct(private array $fields)
    {
    }

    public static function decode(string $json): self
    {
        try {
            $fields = json_decode($json, true, flags: \JSON_THROW_ON_ERROR);
        } catch (JsonException $jsonException) {
            throw new WorkerFailed('The message is not JSON: '.$jsonException->getMessage(), previous: $jsonException);
        }

        return \is_array($fields) ? new self($fields) : throw new WorkerFailed('The message is not a JSON object.');
    }

    /**
     * @param array<string, mixed> $fields
     */
    public static function encode(array $fields): string
    {
        // A substituted byte is better than a lost message: only the text of an error may hold one.
        return json_encode($fields, \JSON_THROW_ON_ERROR | \JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function has(string $field): bool
    {
        return isset($this->fields[$field]);
    }

    public function string(int|string $field): string
    {
        $value = $this->fields[$field] ?? null;

        return \is_string($value) ? $value : throw $this->unexpected($field);
    }

    public function int(string $field): int
    {
        $value = $this->fields[$field] ?? null;

        return \is_int($value) ? $value : throw $this->unexpected($field);
    }

    public function object(int|string $field): self
    {
        $value = $this->fields[$field] ?? null;

        return \is_array($value) ? new self($value) : throw $this->unexpected($field);
    }

    /**
     * @return list<string>
     */
    private function strings(string $field): array
    {
        $list = $this->object($field);

        return array_map($list->string(...), array_keys($list->fields));
    }

    /**
     * @return list<self>
     */
    public function objects(string $field): array
    {
        $list = $this->object($field);

        return array_map($list->object(...), array_keys($list->fields));
    }

    public function variant(): Variant
    {
        return new Variant(
            $this->string('file'),
            $this->string('class'),
            $this->string('method'),
            $this->string('set'),
            $this->int('revolutions'),
            $this->int('iterations'),
            $this->int('warmup'),
            $this->strings('groups'),
            $this->strings('beforeMethods'),
            $this->strings('afterMethods'),
            $this->has('workerMode') ? $this->object('workerMode')->workerMode() : null,
        );
    }

    public function measurement(): Measurement
    {
        return new Measurement($this->int('nanoseconds'), $this->int('revolutions'), $this->int('peakMemory'), $this->optionalInt('queries'), $this->optionalInt('retainedMemory'));
    }

    private function workerMode(): WorkerMode
    {
        return new WorkerMode($this->string('reset'), $this->strings('tenants'));
    }

    private function optionalInt(string $field): ?int
    {
        return $this->has($field) ? $this->int($field) : null;
    }

    private function unexpected(int|string $field): WorkerFailed
    {
        return new WorkerFailed(\sprintf('The message has no valid "%s".', $field));
    }
}
