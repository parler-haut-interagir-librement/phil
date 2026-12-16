<?php

declare(strict_types=1);

namespace Phil\FraudSignals;

use Phil\FraudSignals\Contract\CounterStoreInterface;
use Psr\Clock\ClockInterface;

/**
 * The counters in memory, for tests, scripts and an application that runs one process. Its keys are bounded: past the
 * bound, the expired windows go first, then the oldest.
 */
final class InMemoryCounterStore implements CounterStoreInterface
{
    public const int DEFAULT_MAX_KEYS = 100_000;

    /** @var array<string, array{int, int}> the count and the end of the window, by key */
    private array $windows = [];

    public function __construct(private readonly ClockInterface $clock, private readonly int $maxKeys = self::DEFAULT_MAX_KEYS)
    {
        Weight::check($maxKeys, 1, 10_000_000, 'number of keys of the store');
    }

    public function hit(string $key, int $windowSeconds): int
    {
        $now = $this->clock->now()->getTimestamp();
        $window = $this->windows[$key] ?? null;

        if (null !== $window && $window[1] > $now) {
            $this->windows[$key] = [$window[0] + 1, $window[1]];

            return $window[0] + 1;
        }

        unset($this->windows[$key]);

        if (\count($this->windows) >= $this->maxKeys) {
            $this->evict($now);
        }

        $this->windows[$key] = [1, $now + $windowSeconds];

        return 1;
    }

    /**
     * The number of keys the store holds.
     */
    public function count(): int
    {
        return \count($this->windows);
    }

    private function evict(int $now): void
    {
        $this->windows = array_filter($this->windows, static fn (array $window): bool => $window[1] > $now);
        $this->windows = \array_slice($this->windows, max(0, \count($this->windows) - $this->maxKeys + 1), null, true);
    }
}
