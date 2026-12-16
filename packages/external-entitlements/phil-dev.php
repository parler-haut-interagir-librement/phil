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
        // Any bytes as a webhook body: refused, ignored, or read into a membership the ledger applies idempotently.
        'targets' => [
            'github-sponsorship' => 'tests/Fuzz/github-sponsorship.php',
            'kofi-payment' => 'tests/Fuzz/kofi-payment.php',
            'patreon-member' => 'tests/Fuzz/patreon-member.php',
        ],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    'docs' => ['public' => true, 'translations' => 'blocking'],
];
