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
        // A page of events from Tabletop.Events: read, or refused with InvalidImport alone.
        'targets' => ['convention-tabletop-events' => 'tests/Fuzz/tabletop-events-reader.php'],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    'deptrac' => [
        // The store and its tables read and write through Doctrine DBAL.
        'allow' => ['^Doctrine\\\\DBAL\\\\.*'],
    ],
    'docs' => [
        'public' => true,
        'translations' => 'blocking',
        // The French of a session taken off the calendar.
        'words' => ['dépublie', 'dépubliée', 'dépubliées', 'Dépubliez', 'frab', 'C3VOC', 'Engelsystem', 'Warhorn'],
    ],
];
