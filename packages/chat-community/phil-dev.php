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
    'infection' => [
        'mutators' => [
            // A Symfony response left unread checks its status when it is destroyed, before the gateway method returns:
            // reading the headers makes the wait explicit, it does not change when the error is thrown.
            'MethodCallRemoval' => ['ignoreSourceCodeByRegex' => ['\\$response->getHeaders\\(\\);']],
        ],
    ],
    'fuzz' => [
        // Any body the Discord API may answer, read strictly: refused with UnexpectedResponse alone.
        'targets' => ['chat-community-discord' => 'tests/Fuzz/discord-payloads.php'],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    'docs' => ['public' => true, 'translations' => 'blocking'],
];
