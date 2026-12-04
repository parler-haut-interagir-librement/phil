<?php

declare(strict_types=1);

namespace Phil\CommerceLogisticsBundle\Domain\Delivery;

/**
 * How much of an order has left: `NotRequired` for an order whose lines none ship, a workshop or a download alone.
 */
enum FulfilmentState: string
{
    case Unshipped = 'unshipped';
    case Partial = 'partial';
    case Shipped = 'shipped';
    case NotRequired = 'not_required';
}
