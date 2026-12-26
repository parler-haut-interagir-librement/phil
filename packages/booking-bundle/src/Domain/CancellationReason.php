<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Domain;

/**
 * Why an appointment was cancelled, chosen from a closed list: a free text could name a person or an illness, and is
 * neither kept nor counted.
 */
enum CancellationReason: string
{
    case ScheduleConflict = 'schedule_conflict';

    case NoLongerNeeded = 'no_longer_needed';

    case FoundElsewhere = 'found_elsewhere';

    case Unavailable = 'unavailable';

    case Other = 'other';
}
