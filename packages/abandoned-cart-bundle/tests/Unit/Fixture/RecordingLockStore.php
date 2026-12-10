<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Tests\Unit\Fixture;

use Override;
use Symfony\Component\Lock\Key;
use Symfony\Component\Lock\Store\InMemoryStore;

/**
 * A lock store in memory that records, by resource, every lifetime a lock asked for: once when it is acquired, once
 * more at each refresh.
 */
final class RecordingLockStore extends InMemoryStore
{
    /** @var array<string, list<float>> */
    public array $lifetimes = [];

    #[Override]
    public function putOffExpiration(Key $key, float $ttl): void
    {
        $this->lifetimes[(string) $key][] = $ttl;

        parent::putOffExpiration($key, $ttl);
    }
}
