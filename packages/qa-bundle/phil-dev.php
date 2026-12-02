<?php

declare(strict_types=1);

use Phil\QaBundle\Application\QaMaintenance;

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'docs' => ['public' => true, 'translations' => 'blocking'],
    'infection' => [
        'mutators' => [
            // An UPDATE query of Doctrine returns the number of rows as an integer: the other branch only satisfies the
            // return type, and no query reaches it.
            'DecrementInteger' => ['ignoreSourceCodeByRegex' => ['.*\\$changed : 0;.*']],
            'IncrementInteger' => ['ignoreSourceCodeByRegex' => ['.*\\$changed : 0;.*']],
            // Adding a boolean to an integer counts it as 0 or 1 in PHP, with the cast as without it.
            'CastInt' => ['ignoreSourceCodeByRegex' => ['.*\\(int\\) \\$question->forget\\(.*']],
            // Without the early return of a question, its identifier is looked up among the answers, and no answer
            // carries the identifier of a question: the lookup finds nothing.
            'ReturnRemoval' => ['ignore' => [QaMaintenance::class.'::forgetVote']],
        ],
    ],
];
