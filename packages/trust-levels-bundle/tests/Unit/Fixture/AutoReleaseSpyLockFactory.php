<?php

declare(strict_types=1);

namespace Phil\TrustLevelsBundle\Tests\Unit\Fixture;

use Override;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\SharedLockInterface;

/**
 * A lock factory that records whether the locks it creates release themselves when they are destroyed.
 */
final class AutoReleaseSpyLockFactory extends LockFactory
{
    public ?bool $autoRelease = null;

    #[Override]
    public function createLock(string $resource, ?float $ttl = 300.0, bool $autoRelease = true): SharedLockInterface
    {
        $this->autoRelease = $autoRelease;

        return parent::createLock($resource, $ttl, $autoRelease);
    }
}
