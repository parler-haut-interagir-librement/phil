<?php

declare(strict_types=1);

/*
 * The labels of the domain `phil_notifications` that follow a count, in English, in ICU MessageFormat: `{count}` chooses
 * the plural form and `#` prints it in the number format of the locale.
 */
return [
    'centre.unread' => '{count, plural, =0 {No unread notification} =1 {One unread notification} one {# unread notification} other {# unread notifications}}',
    'digest.left' => '{count, plural, =1 {One more notification waits in your notification centre.} one {# more notification waits in your notification centre.} other {# more notifications wait in your notification centre.}}',
    'digest.subject.daily' => '{count, plural, =1 {Your notification of the day} one {Your # notification of the day} other {Your # notifications of the day}}',
    'digest.subject.weekly' => '{count, plural, =1 {Your notification of the week} one {Your # notification of the week} other {Your # notifications of the week}}',
];
