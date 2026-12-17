<?php

declare(strict_types=1);

namespace Phil\McpBundle\Application\Contract;

use Closure;

/**
 * Lets one process at a time read and change the approvals: two identical calls made at the same instant would
 * otherwise both use the one approval a person gave, or both ask for one.
 */
interface ApprovalLock
{
    /**
     * @template T
     *
     * @param Closure(): T $critical
     *
     * @return T
     */
    public function hold(Closure $critical): mixed;
}
