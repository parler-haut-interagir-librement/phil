<?php

declare(strict_types=1);

namespace Phil\Bench;

use Phil\Bench\Attribute\WorkerMode;
use Phil\Bench\Exception\InvalidSetting;

/**
 * A subject with one of its parameter sets, and how to measure it.
 */
final readonly class Variant
{
    public const int DEFAULT_REVOLUTIONS = 100;

    public const int DEFAULT_ITERATIONS = 5;

    public const int DEFAULT_WARMUP = 1;

    /**
     * @param string       $set           the name of the parameter set, empty for a subject without a provider
     * @param list<string> $groups
     * @param list<string> $beforeMethods
     * @param list<string> $afterMethods
     */
    public function __construct(
        public string $file,
        public string $class,
        public string $method,
        public string $set = '',
        public int $revolutions = self::DEFAULT_REVOLUTIONS,
        public int $iterations = self::DEFAULT_ITERATIONS,
        public int $warmup = self::DEFAULT_WARMUP,
        public array $groups = [],
        public array $beforeMethods = [],
        public array $afterMethods = [],
        public ?WorkerMode $workerMode = null,
    ) {
        InvalidSetting::unlessAtLeast(1, $revolutions, 'A number of revolutions');
        InvalidSetting::unlessAtLeast(1, $iterations, 'A number of iterations');
        InvalidSetting::unlessAtLeast(0, $warmup, 'A warm-up');
    }

    /**
     * The same subject, with the settings that are given in place of its own.
     */
    public function with(?int $revolutions = null, ?int $iterations = null, ?int $warmup = null): self
    {
        return new self(
            $this->file,
            $this->class,
            $this->method,
            $this->set,
            $revolutions ?? $this->revolutions,
            $iterations ?? $this->iterations,
            $warmup ?? $this->warmup,
            $this->groups,
            $this->beforeMethods,
            $this->afterMethods,
            $this->workerMode,
        );
    }

    public function name(): string
    {
        return $this->class.'::'.$this->method.('' === $this->set ? '' : ' ('.$this->set.')');
    }
}
