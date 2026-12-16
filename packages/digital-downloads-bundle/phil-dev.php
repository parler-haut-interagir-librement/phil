<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'deptrac' => [
        // The schema listener adds the tables of phil/digital-downloads to the schema of a Doctrine DBAL connection.
        'allow' => ['^Doctrine\\\\DBAL\\\\.*'],
    ],
    'docs' => ['public' => true, 'translations' => 'blocking'],
];
