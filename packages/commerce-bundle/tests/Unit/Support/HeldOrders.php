<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Tests\Unit\Support;

use Override;
use Phil\CommerceBundle\Application\Contract\FrozenOrders;

/**
 * Holds the orders of the given numbers, as a payment plan holds the order it pays.
 */
final class HeldOrders implements FrozenOrders
{
    /** @var list<string> */
    public array $numbers;

    public function __construct(string ...$numbers)
    {
        $this->numbers = array_values($numbers);
    }

    #[Override]
    public function isFrozen(string $orderNumber): bool
    {
        return \in_array($orderNumber, $this->numbers, true);
    }
}
