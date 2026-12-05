<?php

declare(strict_types=1);

namespace Phil\SearchLoupe\Tests\Unit\Fixtures;

use Loupe\Loupe\Configuration;
use Loupe\Loupe\Loupe;
use Loupe\Loupe\LoupeFactory;
use Loupe\Loupe\LoupeFactoryInterface;
use Override;
use Phil\SearchLoupe\LoupeIndex;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\FlockStore;

/**
 * Loupe's factory, recording each Loupe it opens and whether the index's lock was held while it did.
 */
final class RecordingLoupeFactory implements LoupeFactoryInterface
{
    /**
     * @var list<bool>
     */
    private array $opened = [];

    private readonly LoupeFactory $factory;

    public function __construct()
    {
        $this->factory = new LoupeFactory();
    }

    #[Override]
    public function create(string $dataDir, Configuration $configuration): Loupe
    {
        $this->opened[] = $this->locked(\dirname($dataDir));

        return $this->factory->create($dataDir, $configuration);
    }

    #[Override]
    public function createInMemory(Configuration $configuration): Loupe
    {
        $this->opened[] = false;

        return $this->factory->createInMemory($configuration);
    }

    /**
     * @return list<bool> for each Loupe opened, whether another process held the index's lock
     */
    public function opened(): array
    {
        return $this->opened;
    }

    /**
     * Whether the lock of the index in this directory is held: taken at once, without waiting, through a flock store
     * of its own — a lock file handle of its own —, then freed.
     */
    private function locked(string $directory): bool
    {
        $lock = new LockFactory(new FlockStore($directory))->createLock(LoupeIndex::LOCK_PREFIX.hash('sha256', $directory));
        $free = $lock->acquire();
        $lock->release();

        return !$free;
    }
}
