<?php

declare(strict_types=1);

namespace Phil\McpBundle\Application\Contract;

use Phil\McpBundle\Domain\Caller;

/**
 * Who makes the current call.
 */
interface CallerResolver
{
    /**
     * @return Caller|null null when nobody authenticated the call
     */
    public function current(): ?Caller;
}
