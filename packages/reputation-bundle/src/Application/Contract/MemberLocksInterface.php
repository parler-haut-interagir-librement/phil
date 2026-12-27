<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Application\Contract;

use Closure;

/**
 * Runs the changes of one member's ledger one at a time: two recognitions of the same member at once would otherwise
 * both pass the check of serial voting.
 */
interface MemberLocksInterface
{
    /**
     * @template T
     *
     * @param Closure(): T $work
     *
     * @return T
     */
    public function synchronized(string $member, Closure $work): mixed;
}
