<?php

declare(strict_types=1);

namespace Phil\FraudSignalsBundle\Tests\Fixture;

use Override;
use Symfony\Component\Lock\BlockingStoreInterface;
use Symfony\Component\Lock\Key;

/**
 * A lock store that writes down when a lock is taken, waiting or not, and released.
 */
final class RecordingLockStore implements BlockingStoreInterface
{
    /** @var list<string> */
    public array $calls = [];

    /** @var array<string, true> */
    private array $held = [];

    #[Override]
    public function waitAndSave(Key $key): void
    {
        $this->calls[] = 'wait '.$key;
        $this->held[(string) $key] = true;
    }

    #[Override]
    public function save(Key $key): void
    {
        $this->calls[] = 'save '.$key;
        $this->held[(string) $key] = true;
    }

    #[Override]
    public function delete(Key $key): void
    {
        $this->calls[] = 'delete '.$key;
        unset($this->held[(string) $key]);
    }

    #[Override]
    public function exists(Key $key): bool
    {
        return isset($this->held[(string) $key]);
    }

    #[Override]
    public function putOffExpiration(Key $key, float $ttl): void
    {
    }
}
