<?php

declare(strict_types=1);

/*
 * The labels of the domain `phil_poll` that follow a count, in English, in ICU MessageFormat: `{count}` chooses
 * the plural form and `#` prints it in the number format of the locale.
 */
return [
    'ballot.help.seats' => '{count, plural, =1 {One seat is filled.} one {# seat is filled.} other {# seats are filled.}}',
    'results.ballots' => '{count, plural, =0 {No ballot.} one {# ballot.} other {# ballots.}}',
    'results.abstentions' => '{count, plural, one {# of them blank.} other {# of them blank.}}',
    'results.mean' => '{count, plural, one {Mean mark: {mean}, from # mark.} other {Mean mark: {mean}, from # marks.}}',
];
