<?php

declare(strict_types=1);

/*
 * The labels of the domain `phil_notifications` that follow a count, in French, in ICU MessageFormat: `{count}` chooses
 * the plural form and `#` prints it in the number format of the locale.
 */
return [
    'follow.activity.body' => '{count, plural, =1 {{actor} a ajouté quelque chose.} one {# nouvelle activité.} other {# nouvelles activités.}}',
    'follow.activity_quiet.body' => '{count, plural, =1 {Une de plus depuis votre dernière notification.} one {# de plus depuis votre dernière notification.} other {# de plus depuis votre dernière notification.}}',
];
