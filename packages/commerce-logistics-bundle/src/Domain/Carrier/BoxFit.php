<?php

declare(strict_types=1);

namespace Phil\CommerceLogisticsBundle\Domain\Carrier;

/**
 * How a parcel's weight compares with its box's limit.
 */
enum BoxFit: string
{
    case Within = 'within';
    case Overweight = 'overweight';
    /** The box has no limit entered: nothing says the parcel fits. */
    case Unknown = 'unknown';
}
