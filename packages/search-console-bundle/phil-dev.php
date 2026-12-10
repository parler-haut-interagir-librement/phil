<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'deptrac' => [
        // The store and its tables read and write through Doctrine DBAL.
        'allow' => ['^Doctrine\\\\DBAL\\\\.*'],
    ],
    'docs' => [
        'public' => true,
        'translations' => 'blocking',
        // The French of the rows most clicked.
        'words' => ['cliquées'],
    ],
];
