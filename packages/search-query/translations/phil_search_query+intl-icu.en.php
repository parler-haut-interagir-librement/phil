<?php

declare(strict_types=1);

/*
 * The messages of the problems in English, in ICU MessageFormat, by kind of problem.
 */

use Phil\SearchQuery\ProblemKind;

return array_combine(
    array_column(ProblemKind::cases(), 'value'),
    array_map(static fn (ProblemKind $kind): string => $kind->english(), ProblemKind::cases()),
);
