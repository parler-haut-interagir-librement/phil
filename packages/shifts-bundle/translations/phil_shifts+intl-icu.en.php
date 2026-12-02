<?php

declare(strict_types=1);

/*
 * The labels of the domain `phil_shifts` that follow a count, in English, in ICU MessageFormat: `{count}` chooses
 * the plural form and `#` prints it in the number format of the locale.
 */
return [
    'shift.minutes' => '{count, plural, =1 {one minute} one {# minute} other {# minutes}}',
    'shift.places_left' => '{count, plural, =0 {Full: {capacity} places taken.} =1 {One place left of {capacity}.} one {# place left of {capacity}.} other {# places left of {capacity}.}}',
    'mine.served' => '{count, plural, =0 {No shift served yet.} =1 {{hours} hours served on one shift, {weighted} weighted.} one {{hours} hours served on # shift, {weighted} weighted.} other {{hours} hours served on # shifts, {weighted} weighted.}}',
    'manage.interested' => '{count, plural, =1 {one interested} one {# interested} other {# interested}}',
];
