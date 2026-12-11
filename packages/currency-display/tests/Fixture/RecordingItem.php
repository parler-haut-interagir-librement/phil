<?php

declare(strict_types=1);

namespace Phil\CurrencyDisplay\Tests\Fixture;

use DateInterval;
use DateTimeInterface;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * The item a RecordingCache hands to the callback: its lifetime goes to the pool's record.
 */
final readonly class RecordingItem implements ItemInterface
{
    public function __construct(
        private RecordingCache $cache,
        private string $key,
    ) {
    }

    public function getKey(): string
    {
        return $this->key;
    }

    public function get(): mixed
    {
        return null;
    }

    public function isHit(): bool
    {
        return false;
    }

    public function set(mixed $value): static
    {
        return $this;
    }

    public function expiresAt(?DateTimeInterface $expiration): static
    {
        return $this;
    }

    public function expiresAfter(DateInterval|int|null $time): static
    {
        $this->cache->lifetimes[] = $time;

        return $this;
    }

    public function tag(string|iterable $tags): static
    {
        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function getMetadata(): array
    {
        return [];
    }
}
