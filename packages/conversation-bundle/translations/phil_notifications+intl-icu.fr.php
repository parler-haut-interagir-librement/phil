<?php

declare(strict_types=1);

/*
 * The body of the notification type the bundle declares, in French, in ICU MessageFormat: `{count}` chooses the plural
 * form and `#` prints it in the number format of the locale.
 */
return [
    'phil_conversation.message.body' => '{count, plural, =1 {Vous avez un nouveau message.} one {Vous avez # nouveau message.} other {Vous avez # nouveaux messages.}}',
];
