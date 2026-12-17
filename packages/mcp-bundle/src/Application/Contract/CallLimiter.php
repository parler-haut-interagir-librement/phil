<?php

declare(strict_types=1);

namespace Phil\McpBundle\Application\Contract;

use Phil\McpBundle\Domain\Caller;

/**
 * How many tool calls a caller may make.
 */
interface CallLimiter
{
    /**
     * Counts one call.
     *
     * @return bool false when the caller is over its limit
     */
    public function consume(Caller $caller): bool;
}
