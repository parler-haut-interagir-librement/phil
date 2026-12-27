<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Tests\Unit\Fixture;

use Closure;
use Override;
use Phil\ReputationBundle\Application\Contract\LedgerTransactionInterface;
use Phil\ReputationBundle\Application\Contract\MemberLocksInterface;

/**
 * A lock and a transaction that note when they open and close.
 */
final class WatchedTransaction implements LedgerTransactionInterface, MemberLocksInterface
{
    /** @var list<string> */
    public array $steps = [];

    #[Override]
    public function run(Closure $work): mixed
    {
        $this->steps[] = 'begin';
        $result = $work();
        $this->steps[] = 'commit';

        return $result;
    }

    #[Override]
    public function synchronized(string $member, Closure $work): mixed
    {
        $this->steps[] = 'lock '.$member;

        try {
            return $work();
        } finally {
            $this->steps[] = 'release';
        }
    }
}
