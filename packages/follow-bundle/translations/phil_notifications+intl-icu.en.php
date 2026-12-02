<?php

declare(strict_types=1);

/*
 * The labels of the domain `phil_notifications` that follow a count, in English, in ICU MessageFormat: `{count}` chooses
 * the plural form and `#` prints it in the number format of the locale.
 */
return [
    'follow.activity.body' => '{count, plural, =1 {{actor} added something.} one {# new activity.} other {# new activities.}}',
    'follow.activity_quiet.body' => '{count, plural, =1 {One more since your last notification.} one {# more since your last notification.} other {# more since your last notification.}}',
];
