<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'docs' => [
        'public' => true,
        'translations' => 'blocking',
        'words' => ['normaliseur'],
    ],
    'phpstan' => [
        // The fuzz targets run inside nikic/php-fuzzer, which gives them `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
    ],
    'deptrac' => [
        // The inline HTML of a block is read with the parser of PHP, `Dom\HTMLDocument`.
        'ruleset' => [
            'PhilContentArchive' => ['DefaultAllowed', 'PhilContentTransfer', 'PhilMarkup', 'PhilMarkupAdapter', 'PhilUjo', 'AllowedDom'],
        ],
    ],
    'psalm' => [
        'suppress' => [
            // The fingerprints of two revisions of one history, both already read by the caller: neither is a secret.
            'TaintedTimingComparison' => ['src/Revision/Revisions.php'],
        ],
    ],
    'infection' => [
        // Nearly every test writes Markdown, and coverage makes them slow enough to pass the 10 seconds of a mutant.
        'timeout' => 60,
        'mutators' => [
            // `json_encode()` writes the public properties of an ItemRef, which are the same two today: the format of the
            // archive must not change with that class.
            'UnwrapArrayMap' => [
                'ignoreSourceCodeByRegex' => ['.*array_map\\(\\$this->ref\\(\\.\\.\\.\\), .*'],
            ],
        ],
    ],
    'fuzz' => [
        // Archives and texts nobody wrote, from the seeds of tests/Fuzz/corpus/<target>.
        'targets' => [
            'content-archive-read' => 'tests/Fuzz/content-archive-read.php',
            'content-archive-markdown' => 'tests/Fuzz/content-archive-markdown.php',
        ],
    ],
];
