<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'deptrac' => [
        // Feed\ReleaseNotesFeed is the optional integration with phil/feed-bundle, suggested and not required: the
        // library sees the domain and application layers of the bundle whose FeedSource it implements.
        'ruleset' => [
            'PhilReleaseNotes' => ['DefaultAllowed', 'PhilMigration', 'PhilPublishing', 'PhilFeedBundleDomain', 'PhilFeedBundleApplication'],
        ],
    ],
    'phpstan' => [
        // The fuzz targets run inside nikic/php-fuzzer, which gives them `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
    ],
    'fuzz' => [
        // The note reader, on any line a migration's message could hold.
        // phil-dev keys the targets of every package by name: this one carries the package's, so as not to replace another's.
        'targets' => [
            'release-note-line' => 'tests/Fuzz/release-note-line.php',
        ],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    'docs' => ['public' => true, 'translations' => 'blocking'],
];
