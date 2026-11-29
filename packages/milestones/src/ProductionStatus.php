<?php

declare(strict_types=1);

namespace Phil\Milestones;

/**
 * Where an item made only on enough orders stands.
 */
enum ProductionStatus: string
{
    /** Orders are still taken and the minimum is not reached yet. */
    case Open = 'open';

    /** The minimum is reached: the item will be made, and the orders charged. */
    case Confirmed = 'confirmed';

    /** The deadline passed below the minimum: the item will not be made, and the orders are cancelled or refunded. */
    case Cancelled = 'cancelled';
}
