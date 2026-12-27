<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Application;

use Closure;
use Override;
use Phil\ReputationBundle\Application\Contract\MemberLocksInterface;

/**
 * Runs the changes without a lock, when the application has no lock factory.
 */
final readonly class NoMemberLocks implements MemberLocksInterface
{
    #[Override]
    public function synchronized(string $member, Closure $work): mixed
    {
        return $work();
    }
}
