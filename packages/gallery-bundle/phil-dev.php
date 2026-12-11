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
    'infection' => [
        'mutators' => [
            // SQLite, the database of the tests, gives the maximum as an int already; the cast is for MySQL and
            // PostgreSQL, which give it as a string.
            'CastInt' => ['ignoreSourceCodeByRegex' => ['.*null === \\$last \\? 0 : \\(int\\) \\$last \\+ 1.*']],
        ],
    ],
    'fuzz' => [
        // A stored smart rule, read strictly: refused with InvalidGallery alone, or written back as it was read.
        'targets' => ['gallery-smart-rule' => 'tests/Fuzz/smart-rule.php'],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    'js' => ['paths' => ['assets', 'tests/js']],
    'docs' => ['public' => true, 'translations' => 'blocking'],
];
