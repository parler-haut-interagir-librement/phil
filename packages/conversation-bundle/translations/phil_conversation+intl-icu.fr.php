<?php

declare(strict_types=1);

/*
 * The labels of the domain `phil_conversation` that follow a count, in French, in ICU MessageFormat: `{count}` chooses
 * the plural form and `#` prints it in the number format of the locale.
 */
return [
    'inbox.unread' => '{count, plural, =0 {Aucune conversation non lue} =1 {Une conversation non lue} one {# conversation non lue} other {# conversations non lues}}',
    'inbox.new' => '{count, plural, =1 {Un nouveau} one {# nouveau} other {# nouveaux}}',
];
