<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle;

/**
 * The first notice of an inactive account, or one of its reminders.
 */
enum NoticeKind: string
{
    case Warning = 'warning';
    case Reminder = 'reminder';
}
