<?php

declare(strict_types=1);

namespace Phil\McpBundle\Tests\Fixture;

use Closure;
use Override;
use Phil\McpBundle\Application\Contract\ApprovalLock;

final class CountingLock implements ApprovalLock
{
    public int $holds = 0;

    public bool $held = false;

    #[Override]
    public function hold(Closure $critical): mixed
    {
        ++$this->holds;
        $this->held = true;

        try {
            return $critical();
        } finally {
            $this->held = false;
        }
    }
}
