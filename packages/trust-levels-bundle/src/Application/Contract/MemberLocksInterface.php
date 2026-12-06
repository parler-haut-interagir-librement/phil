<?php

declare(strict_types=1);

namespace Phil\TrustLevelsBundle\Application\Contract;

use Closure;

/**
 * Runs the changes of one member one at a time, so that an evaluation and a level set by hand never write over each
 * other.
 */
interface MemberLocksInterface
{
    /**
     * Runs the work while no other change of the member runs, and gives its result.
     *
     * @template T
     *
     * @param Closure(): T $work
     *
     * @return T
     */
    public function synchronized(string $member, Closure $work): mixed;
}
