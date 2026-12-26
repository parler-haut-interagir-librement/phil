<?php

declare(strict_types=1);

/*
 * The messages of the problems in English, in ICU MessageFormat, by kind of problem.
 */

use Phil\SearchQuery\ProblemKind;

$messages = [];

foreach (ProblemKind::cases() as $kind) {
    $messages[$kind->value] = $kind->english();
}

return $messages;
