<?php

declare(strict_types=1);

namespace Phil\ExpensesBundle\Domain\Event;

/**
 * The requester withdrew the claim before any decision.
 */
final readonly class ExpenseWithdrawn extends ExpenseEvent
{
}
