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
            'PhilUserLists' => '^Phil\\\\UserLists\\\\(?!Dbal\\\\).*',
            'PhilUserListsAdapter' => '^Phil\\\\UserLists\\\\Dbal\\\\.*',
        ],
        'ruleset' => [
            'PhilUserLists' => ['DefaultAllowed'],
            'PhilUserListsAdapter' => ['PhilUserLists', 'DefaultAllowed', 'AllowedDoctrineDBAL'],
        ],
    ],
    'phpstan' => [
        // The fuzz targets run inside nikic/php-fuzzer, which gives them `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
    ],
    'fuzz' => [
        // The list reader, on any JSON a form, an API request or an import could give.
        'targets' => [
            'list-definition' => 'tests/Fuzz/list-definition.php',
        ],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    'docs' => ['public' => true, 'translations' => 'blocking'],
];
