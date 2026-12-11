<?php

declare(strict_types=1);

namespace Phil\CommercePromotionsBundle\Domain\Promotion;

/**
 * What the margin floor does when the promotions, stacked, take a line below it.
 */
enum MarginFloorAction: string
{
    /** The discounts stay; `MarginFloor::breaches()` names the lines, for the till or the back office to warn. */
    case Warn = 'warn';

    /** The discounts are cut back, the last promotion first, so that the line stays at the floor. */
    case Refuse = 'refuse';
}
