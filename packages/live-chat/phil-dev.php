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
        // The visitor name, on any bytes a form could send; and the plain-text transcript, on any message a visitor or
        // an agent could write.
        // phil-dev keys the targets of every package by name: these carry the package's, so as not to replace another's.
        'targets' => [
            'live-chat-visitor-name' => 'tests/Fuzz/live-chat-visitor-name.php',
            'live-chat-transcript' => 'tests/Fuzz/live-chat-transcript.php',
        ],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    'deptrac' => [
        // Built on the conversations, as phil/conversation-bundle documents in "Building on the bundle": the library
        // starts and joins conversations through `Conversations` and names them by the bundle's value objects. It never
        // sees the bundle's infrastructure; its tests build the bundle's DBAL stores on SQLite. `HelpdeskHandoff` adopts
        // the conversation of an offline chat through phil/helpdesk-bundle's `Helpdesk`, in the same way.
        'ruleset' => [
            'PhilLiveChat' => ['DefaultAllowed', 'PhilConversationBundleDomain', 'PhilConversationBundleApplication', 'PhilHelpdeskBundleDomain', 'PhilHelpdeskBundleApplication'],
        ],
    ],
    'docs' => ['public' => true, 'translations' => 'blocking'],
];
