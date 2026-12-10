<?php

declare(strict_types=1);

namespace Phil\SearchLoupe\Tests\Unit\Fixtures;

use Override;
use Symfony\Component\Lock\BlockingStoreInterface;
use Symfony\Component\Lock\Exception\LockStorageException;
use Symfony\Component\Lock\Key;
use Symfony\Component\Lock\PersistingStoreInterface;
use Symfony\Component\Lock\Store\NullStore;

/**
 * A store of Symfony Lock that grants every lock and records how each one is taken and freed — `exclusive`,
 * `shared`, `free` — with its name, and the lifetimes it is asked to give them; failing, it refuses every lock.
 */
final class RecordingLockStore extends NullStore implements BlockingStoreInterface
{
    /** @var list<array{string, string}> */
    public array $calls = [];

    /** @var list<float> */
    public array $ttls = [];

    public bool $failing = false;

    #[Override]
    public function save(Key $key): void
    {
        $this->record('exclusive', $key);
    }

    #[Override]
    public function waitAndSave(Key $key): void
    {
        $this->record('exclusive', $key);
    }

    #[Override]
    public function saveRead(Key $key): void
    {
        $this->record('shared', $key);
    }

    #[Override]
    public function waitAndSaveRead(Key $key): void
    {
        $this->record('shared', $key);
    }

    #[Override]
    public function delete(Key $key): void
    {
        $this->calls[] = ['free', (string) $key];
    }

    #[Override]
    public function putOffExpiration(Key $key, float $ttl): void
    {
        $this->ttls[] = $ttl;
    }

    /**
     * The same store without shared locks, as Memcached or a database table: Symfony Lock then takes the exclusive
     * lock when a shared one is asked for.
     */
    public function exclusiveOnly(): PersistingStoreInterface&BlockingStoreInterface
    {
        $store = $this;

        return new readonly class($store) implements PersistingStoreInterface, BlockingStoreInterface {
            public function __construct(
                private RecordingLockStore $store,
            ) {
            }

            #[Override]
            public function save(Key $key): void
            {
                $this->store->save($key);
            }

            #[Override]
            public function waitAndSave(Key $key): void
            {
                $this->store->waitAndSave($key);
            }

            #[Override]
            public function delete(Key $key): void
            {
                $this->store->delete($key);
            }

            #[Override]
            public function exists(Key $key): bool
            {
                return $this->store->exists($key);
            }

            #[Override]
            public function putOffExpiration(Key $key, float $ttl): void
            {
            }
        };
    }

    private function record(string $how, Key $key): void
    {
        if ($this->failing) {
            throw new LockStorageException('The store is down.');
        }

        $this->calls[] = [$how, (string) $key];
    }
}
