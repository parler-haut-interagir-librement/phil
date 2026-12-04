<?php

declare(strict_types=1);

namespace Phil\IdentityProviderGoogleBundle\Tests\Fixture;

use Override;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\SharedLockInterface;

/**
 * A lock factory that keeps every lock it creates: a lock left to the garbage collector releases itself in its
 * destructor, which would hide a lock its holder forgot to release.
 */
final class KeptLocks extends LockFactory
{
    /** @var list<SharedLockInterface> */
    public array $created = [];

    #[Override]
    public function createLock(string $resource, ?float $ttl = 300.0, bool $autoRelease = true): SharedLockInterface
    {
        return $this->created[] = parent::createLock($resource, $ttl, $autoRelease);
    }
}
