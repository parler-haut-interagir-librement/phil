<?php

declare(strict_types=1);

namespace Phil\PageProtection;

/**
 * What a line of the journal records: a protection set where none held, changed, lifted, or reached its end.
 */
enum JournalAction: string
{
    case Protected = 'protected';
    case Changed = 'changed';
    case Lifted = 'lifted';
    case Expired = 'expired';
}
