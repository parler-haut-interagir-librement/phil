<?php

declare(strict_types=1);

namespace Phil\TrustLevelsBundle\Infrastructure\Lock;

use Closure;
use Override;
use Phil\TrustLevelsBundle\Application\Contract\MemberLocksInterface;
use Symfony\Component\Lock\LockFactory;

/**
 * One lock of symfony/lock per member, waited for, released when the work ends or fails, by the release itself and not by the
 * destruction of the lock. The resource is a hash of the
 * member, so that no identifier reaches the lock store in clear.
 */
final readonly class SymfonyMemberLocks implements MemberLocksInterface
{
    public const string PREFIX = 'phil_trust_levels.member.';

    /**
     * @param float $ttl seconds a lock lasts when its process dies before releasing it
     */
    public function __construct(
        private LockFactory $factory,
        private float $ttl = 30.0,
    ) {
    }

    #[Override]
    public function synchronized(string $member, Closure $work): mixed
    {
        $lock = $this->factory->createLock(self::PREFIX.hash('xxh128', $member), $this->ttl, false);
        $lock->acquire(true);

        try {
            return $work();
        } finally {
            $lock->release();
        }
    }
}
