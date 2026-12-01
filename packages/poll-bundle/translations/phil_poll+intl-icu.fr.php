<?php

declare(strict_types=1);

/*
 * The labels of the domain `phil_poll` that follow a count, in French, in ICU MessageFormat: `{count}` chooses
 * the plural form and `#` prints it in the number format of the locale.
 */
return [
    'ballot.help.seats' => '{count, plural, =1 {Un siège est à pourvoir.} one {# siège est à pourvoir.} other {# sièges sont à pourvoir.}}',
    'results.ballots' => '{count, plural, =0 {Aucun bulletin.} one {# bulletin.} other {# bulletins.}}',
    'results.abstentions' => '{count, plural, one {Dont # blanc.} other {Dont # blancs.}}',
    'results.mean' => '{count, plural, one {Note moyenne : {mean}, sur # note.} other {Note moyenne : {mean}, sur # notes.}}',
];
