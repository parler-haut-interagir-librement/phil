<?php

declare(strict_types=1);

namespace Phil\TrustLevelsBundle\Tests\Unit\Fixture;

use Closure;
use Override;
use Phil\TrustLevelsBundle\Application\Contract\MemberLocksInterface;

/**
 * Runs the work at once and records, for each member, whether the work ran inside the lock.
 */
final class RecordingLocks implements MemberLocksInterface
{
    /** @var list<string> */
    public array $members = [];

    public bool $held = false;

    #[Override]
    public function synchronized(string $member, Closure $work): mixed
    {
        $this->members[] = $member;
        $this->held = true;

        try {
            return $work();
        } finally {
            $this->held = false;
        }
    }
}
