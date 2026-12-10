<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'phpstan' => [
        // The fuzz targets run inside nikic/php-fuzzer, which gives them `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
    ],
    'fuzz' => [
        // The segment counter and the keyword reader, on any bytes a provider could post.
        'targets' => [
            'sms-text' => 'tests/Fuzz/sms-text.php',
        ],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    'infection' => [
        'mutators' => [
            // `fetchAssociative()` reads the first row only: a larger limit returns the same last record, the limit
            // only spares the server the older ones.
            'IncrementInteger' => [
                'ignoreSourceCodeByRegex' => [
                    '.*->orderBy\\(.id., .DESC.\\)->setMaxResults\\(1\\)->executeQuery\\(\\)->fetchAssociative\\(\\);',
                ],
            ],
        ],
    ],
    'docs' => ['public' => true, 'translations' => 'blocking'],
];
