<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'deptrac' => [
        // The PSR logger is of the default; another package lists it as a layer of its own, which takes it out of the
        // default for the others: the assessor warns through it when observation spares a submission.
        'allow' => ['^Psr\\\\Log\\\\LoggerInterface$'],
    ],
    'phpstan' => [
        // The fuzz targets run inside nikic/php-fuzzer, which gives them `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
    ],
    'infection' => [
        'mutators' => [
            // Halving by a shift of 0 instead of 1 keeps the lookup right: the search then walks down from the last
            // range one by one, slower but with the same answer.
            'DecrementInteger' => ['ignoreSourceCodeByRegex' => ['.*\\$middle = \\(\\$low \\+ \\$high\\) >> 1;.*']],
            // Merging two ranges that end on the same address keeps either end: a later end only must replace it, and
            // `>=` instead of `>` replaces an end by its equal.
            'GreaterThan' => ['ignoreSourceCodeByRegex' => ['.*if \\(strcmp\\(\\$end, \\$ends\\[\\$last\\]\\) > 0\\) \\{.*']],
        ],
    ],
    'fuzz' => [
        // The readers of the lists the application downloads, and the facts of a submission, on any bytes.
        'targets' => [
            'ip-range-list' => 'tests/Fuzz/ip-range-list.php',
            'domain-list' => 'tests/Fuzz/domain-list.php',
            'submission' => 'tests/Fuzz/submission.php',
        ],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    'docs' => ['public' => true, 'translations' => 'blocking'],
];
