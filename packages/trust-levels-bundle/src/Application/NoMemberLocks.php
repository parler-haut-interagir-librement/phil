<?php

declare(strict_types=1);

namespace Phil\TrustLevelsBundle\Application;

use Closure;
use Override;
use Phil\TrustLevelsBundle\Application\Contract\MemberLocksInterface;

/**
 * Runs the work at once, without a lock: for a single process, or when symfony/lock is not installed.
 */
final readonly class NoMemberLocks implements MemberLocksInterface
{
    #[Override]
    public function synchronized(string $member, Closure $work): mixed
    {
        return $work();
    }
}
