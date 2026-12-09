<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'phpstan' => [
        // The fuzz target runs inside nikic/php-fuzzer, which gives it `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
    ],
    'fuzz' => [
        // Texts nobody wrote, checked at both levels in French and in English. phil-dev keys the targets of every
        // package by name: this one carries the package's, so as not to replace another's.
        'targets' => [
            'easy-read-check' => 'tests/Fuzz/easy-read-check.php',
        ],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    'docs' => [
        'public' => true,
        'translations' => 'blocking',
        // The readability formula the documentation sets aside, the French initials of easy read, and the French words
        // the rules look for, quoted in the English documentation.
        'words' => ['Flesch', 'FALC', 'être', "l'école", 'neuf', 'vingt'],
    ],
];
