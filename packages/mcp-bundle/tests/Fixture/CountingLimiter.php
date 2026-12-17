<?php

declare(strict_types=1);

namespace Phil\McpBundle\Tests\Fixture;

use Override;
use Phil\McpBundle\Application\Contract\CallLimiter;
use Phil\McpBundle\Domain\Caller;

/**
 * Accepts a number of calls, then refuses every other.
 */
final class CountingLimiter implements CallLimiter
{
    /** @var list<string> */
    public array $consumed = [];

    public function __construct(
        private int $left = \PHP_INT_MAX,
    ) {
    }

    #[Override]
    public function consume(Caller $caller): bool
    {
        $this->consumed[] = $caller->id;

        return 0 <= --$this->left;
    }
}
