<?php

declare(strict_types=1);

namespace Phil\Availability;

/**
 * Why a person or a resource is away. The values are stable: an application keeps them and translates them.
 */
enum AbsenceReason: string
{
    case Unspecified = 'unspecified';

    case Vacation = 'vacation';

    case Travel = 'travel';

    /** About someone's health: shown to visitors only if the application asks for it. */
    case Sickness = 'sickness';

    /** Parental leave, unpaid leave, bereavement. */
    case Leave = 'leave';

    case Training = 'training';

    /** A resource being repaired, cleaned or checked. */
    case Maintenance = 'maintenance';

    /** Another reason, told by a note if need be. */
    case Other = 'other';
}
