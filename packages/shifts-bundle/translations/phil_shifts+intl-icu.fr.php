<?php

declare(strict_types=1);

/*
 * The labels of the domain `phil_shifts` that follow a count, in French, in ICU MessageFormat: `{count}` chooses
 * the plural form and `#` prints it in the number format of the locale.
 */
return [
    'shift.minutes' => '{count, plural, =1 {une minute} one {# minute} other {# minutes}}',
    'shift.places_left' => '{count, plural, =0 {Complet : {capacity} places prises.} =1 {Une place libre sur {capacity}.} one {# place libre sur {capacity}.} other {# places libres sur {capacity}.}}',
    'mine.served' => '{count, plural, =0 {Aucun quart servi pour l’instant.} =1 {{hours} heures servies à un quart, {weighted} pondérées.} one {{hours} heures servies à # quart, {weighted} pondérées.} other {{hours} heures servies à # quarts, {weighted} pondérées.}}',
    'manage.interested' => '{count, plural, =1 {un intéressé} one {# intéressé} other {# intéressés}}',
];
