<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'infection' => [
        'mutators' => [
            // A DQL delete always answers an integer: the value given otherwise is never read.
            'IncrementInteger' => ['ignoreSourceCodeByRegex' => ['.*\\$removed \\+= \\\\is_int\\(\\$count\\) \\? \\$count : 0;.*']],
            'DecrementInteger' => ['ignoreSourceCodeByRegex' => ['.*\\$removed \\+= \\\\is_int\\(\\$count\\) \\? \\$count : 0;.*']],
        ],
    ],
    'docs' => ['public' => true, 'translations' => 'blocking'],
];
