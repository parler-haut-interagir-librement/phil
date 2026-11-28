<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'docs' => ['public' => true, 'translations' => 'blocking', 'words' => ['Twee', 'Twine', 'IFID', 'Harlowe', 'SugarCube', 'gamebook', 'gamebooks']],
    'fuzz' => [
        // The readers on sources nobody wrote, from the seeds of tests/Fuzz/corpus/<target>.
        'targets' => [
            'story' => 'tests/Fuzz/story.php',
            'twee' => 'tests/Fuzz/twee.php',
        ],
    ],
    'phpstan' => [
        // The fuzz targets run inside nikic/php-fuzzer, which gives them `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
    ],
    'infection' => [
        'mutators' => [
            // `isset()` is true for a stored `false` as for a stored `true`: the marker only has to exist.
            'TrueValue' => [
                'ignoreSourceCodeByRegex' => [
                    '.*\\$seen\\[\\$tag\\] = true;.*',
                    '.*\\$ids\\[\\$choice->id\\] = true;.*',
                ],
            ],
            // PHP keys the text "7" as the integer 7 whatever the cast says; the story and the reading cast the names again.
            'CastString' => [
                'ignoreSourceCodeByRegex' => [
                    '.*\\$declared\\[\\(string\\) \\$name\\] = \\$value;.*',
                    '.*\\$read\\[\\(string\\) \\$name\\] = \\$value;.*',
                ],
            ],
            // Assertions only tell the static analysis what the code above has already settled.
            'LogicalAnd' => ['ignoreSourceCodeByRegex' => ['.*\\\\assert\\(.*']],
            'LogicalOrAllSubExprNegation' => ['ignoreSourceCodeByRegex' => ['.*\\\\assert\\(.*']],
            // `has()` answers false while there are no application facts, so `get()` never reaches them without them.
            'NullSafeMethodCall' => ['ignoreSourceCodeByRegex' => ['.*default => \\$this->application\\?->get\\(\\$name\\),.*']],
        ],
    ],
];
