<?php

declare(strict_types=1);

/*
 * The labels of the domain `phil_conversation` that follow a count, in English, in ICU MessageFormat: `{count}` chooses
 * the plural form and `#` prints it in the number format of the locale.
 */
return [
    'inbox.unread' => '{count, plural, =0 {No unread conversation} =1 {One unread conversation} one {# unread conversation} other {# unread conversations}}',
    'inbox.new' => '{count, plural, =1 {One new} one {# new} other {# new}}',
];
