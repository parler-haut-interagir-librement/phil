<?php

declare(strict_types=1);

namespace Phil\EquipmentRental;

/**
 * How a piece ends its rental. The values are stable: an application keeps them and translates them.
 */
enum PieceCondition: string
{
    /** Back, and offered again after its turnaround. */
    case Good = 'good';

    /** Back, and kept in until it is repaired. */
    case Damaged = 'damaged';

    /** Not coming back: written off in the stockroom. */
    case Lost = 'lost';
}
