<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Record;

/**
 * The last reminder sent for the current verification.
 */
enum ReminderStage: int
{
    case None = 0;

    case Soon = 1;

    case Overdue = 2;
}
