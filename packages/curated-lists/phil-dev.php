<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'deptrac' => [
        // The core is plain PHP; the DBAL store is an adapter, which alone sees Doctrine.
        'allow' => ['^Doctrine\\\\DBAL\\\\.*'],
        'layers' => [
            'PhilCuratedLists' => '^Phil\\\\CuratedLists\\\\(?!Dbal\\\\).*',
            'PhilCuratedListsAdapter' => '^Phil\\\\CuratedLists\\\\Dbal\\\\.*',
        ],
        'ruleset' => [
            'PhilCuratedLists' => ['DefaultAllowed'],
            'PhilCuratedListsAdapter' => ['PhilCuratedLists', 'DefaultAllowed', 'AllowedDoctrineDBAL'],
        ],
    ],
    'phpstan' => [
        // The fuzz targets run inside nikic/php-fuzzer, which gives them `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
    ],
    'fuzz' => [
        // The list reader, on any JSON a form, an API request or an import could give; and the Markdown export, on any
        // label, address and note a content or a member could give.
        // phil-dev keys the targets of every package by name: these carry the package's, so as not to replace another's.
        'targets' => [
            'curated-list-definition' => 'tests/Fuzz/curated-list-definition.php',
            'curated-markdown-export' => 'tests/Fuzz/curated-markdown-export.php',
        ],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    'docs' => ['public' => true, 'translations' => 'blocking'],
];
