<?php

declare(strict_types=1);

namespace Phil\TimezoneDisplay;

/**
 * How people attend an event, which decides whose clock its time is read on.
 */
enum Attendance: string
{
    /** At a venue: the venue's time is the one that counts, the visitor's is shown beside it when it differs. */
    case InPerson = 'in-person';

    /** From anywhere: only the visitor's time matters. */
    case Online = 'online';
}
