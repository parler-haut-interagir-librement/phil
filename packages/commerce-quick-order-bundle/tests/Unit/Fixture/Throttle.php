<?php

declare(strict_types=1);

namespace Phil\CommerceQuickOrderBundle\Tests\Unit\Fixture;

use Override;
use Phil\CommerceQuickOrderBundle\Application\Port\QuickOrderThrottle;
use Phil\CommerceQuickOrderBundle\Domain\ThrottledAction;
use RuntimeException;

/**
 * Records the actions held and what each weighed, and refuses every one once `$allowed` have passed.
 */
final class Throttle implements QuickOrderThrottle
{
    /** @var list<ThrottledAction> */
    public array $held = [];

    /** @var list<int> */
    public array $amounts = [];

    public function __construct(
        private readonly int $allowed = \PHP_INT_MAX,
    ) {
    }

    #[Override]
    public function hold(ThrottledAction $action, int $amount = 1): void
    {
        if (\count($this->held) >= $this->allowed) {
            throw new RuntimeException('Too many requests.');
        }

        $this->held[] = $action;
        $this->amounts[] = $amount;
    }
}
