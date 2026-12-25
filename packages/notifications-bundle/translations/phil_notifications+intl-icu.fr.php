<?php

declare(strict_types=1);

/*
 * The labels of the domain `phil_notifications` that follow a count, in French, in ICU MessageFormat: `{count}` chooses
 * the plural form and `#` prints it in the number format of the locale.
 */
return [
    'centre.unread' => '{count, plural, =0 {Aucune notification non lue} =1 {Une notification non lue} one {# notification non lue} other {# notifications non lues}}',
    'digest.left' => '{count, plural, =1 {Une autre notification vous attend dans votre centre de notifications.} one {# autre notification vous attend dans votre centre de notifications.} other {# autres notifications vous attendent dans votre centre de notifications.}}',
    'digest.subject.daily' => '{count, plural, =1 {Votre notification du jour} one {Votre # notification du jour} other {Vos # notifications du jour}}',
    'digest.subject.weekly' => '{count, plural, =1 {Votre notification de la semaine} one {Votre # notification de la semaine} other {Vos # notifications de la semaine}}',
];
