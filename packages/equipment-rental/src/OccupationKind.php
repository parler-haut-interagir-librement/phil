<?php

declare(strict_types=1);

namespace Phil\EquipmentRental;

/**
 * Why pieces are not free. The values are stable: an application keeps them and translates them.
 */
enum OccupationKind: string
{
    /** Being made ready before a rental; not billed. */
    case Preparation = 'preparation';

    /** With a renter: the only time billed. */
    case Rented = 'rented';

    /** Transported, cleaned or checked after a rental; not billed. */
    case Turnaround = 'turnaround';
}
