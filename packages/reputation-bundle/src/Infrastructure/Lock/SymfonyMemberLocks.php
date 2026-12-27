<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Infrastructure\Lock;

use Closure;
use Override;
use Phil\ReputationBundle\Application\Contract\MemberLocksInterface;
use Symfony\Component\Lock\LockFactory;

/**
 * One lock of symfony/lock per member, waited for and released when the work ends or fails. Without a factory, the work
 * runs without a lock. The resource is a hash, so that no identifier reaches the lock store.
 */
final readonly class SymfonyMemberLocks implements MemberLocksInterface
{
    public const string PREFIX = 'phil_reputation.member.';

    /**
     * @param float $ttl seconds a lock lasts when its process dies before releasing it
     */
    public function __construct(
        private ?LockFactory $factory,
        private float $ttl = 30.0,
    ) {
    }

    #[Override]
    public function synchronized(string $member, Closure $work): mixed
    {
        if (!$this->factory instanceof LockFactory) {
            return $work();
        }

        $lock = $this->factory->createLock(self::PREFIX.hash('sha256', $member), $this->ttl, false);
        $lock->acquire(true);

        try {
            return $work();
        } finally {
            $lock->release();
        }
    }
}
