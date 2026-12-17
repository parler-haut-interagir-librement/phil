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
    'deptrac' => [
        // The repository queries the contracts through the Doctrine ORM, and the command flushes its changes.
        'allow' => ['^Doctrine\\\\ORM\\\\.*'],
    ],
    'fuzz' => [
        'targets' => [
            // Any bytes read from a signing link: refused, or read back as 43 base64url characters.
            'contract-signing-token' => 'tests/Fuzz/signing-token.php',
            // Any value filled into any HTML body: it adds no markup.
            'contract-template-html' => 'tests/Fuzz/template-html.php',
        ],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    'docs' => ['public' => true, 'translations' => 'blocking'],
];
