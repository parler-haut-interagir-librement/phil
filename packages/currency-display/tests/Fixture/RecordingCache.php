<?php

declare(strict_types=1);

namespace Phil\CurrencyDisplay\Tests\Fixture;

use DateInterval;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * A pool that keeps nothing and records the lifetime each answer was given.
 */
final class RecordingCache implements CacheInterface
{
    /** @var list<DateInterval|int|null> */
    public array $lifetimes = [];

    /**
     * @param array<mixed>|null $metadata
     */
    public function get(string $key, callable $callback, ?float $beta = null, ?array &$metadata = null): mixed
    {
        $save = true;

        return $callback(new RecordingItem($this, $key), $save);
    }

    public function delete(string $key): bool
    {
        return true;
    }
}
