<?php

declare(strict_types=1);

namespace Phil\SpacedRepetition;

/**
 * Where a card stands: never reviewed, going through its learning steps, on a schedule in days, or going through its
 * relearning steps after a lapse. The values are fit for a database column.
 */
enum CardState: string
{
    case New = 'new';
    case Learning = 'learning';
    case Review = 'review';
    case Relearning = 'relearning';
}
