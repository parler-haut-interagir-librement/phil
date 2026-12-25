<?php

declare(strict_types=1);

/*
 * The body of the notification type the bundle declares, in English, in ICU MessageFormat: `{count}` chooses the plural
 * form and `#` prints it in the number format of the locale.
 */
return [
    'phil_conversation.message.body' => '{count, plural, =1 {You have a new message.} one {You have # new message.} other {You have # new messages.}}',
];
