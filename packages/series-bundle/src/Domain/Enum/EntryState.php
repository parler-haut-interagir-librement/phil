<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Domain\Enum;

/**
 * Where an entry stands for a member: read, open to read, or still locked.
 */
enum EntryState: string
{
    case Read = 'read';
    case Open = 'open';
    case Locked = 'locked';
}
