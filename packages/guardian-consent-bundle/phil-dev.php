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
    'deptrac' => [
        // The stores read and write the records through the Doctrine ORM, and the transactions through its connection.
        'allow' => ['^Doctrine\\\\ORM\\\\.*', '^Doctrine\\\\DBAL\\\\.*'],
    ],
    'fuzz' => [
        'targets' => [
            // Any bytes typed as a guardian's address: always named, by the same identifier as the address in lowercase.
            'guardian-identifier' => 'tests/Fuzz/guardian-identifier.php',
        ],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    'psalm' => [
        'suppress' => [
            // request_host: the links are on mailer.public_origin; without it, they take the router's host only where
            // framework.trusted_hosts bounds it, the bundle refusing to boot in prod otherwise (LinkOrigin).
            'TaintedCustom' => ['src/Infrastructure/Mailer/MailerNotifier.php'],
        ],
    ],
    'docs' => ['public' => true, 'translations' => 'blocking', 'words' => ['HMAC']],
];
