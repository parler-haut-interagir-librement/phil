<?php

declare(strict_types=1);

use Phil\ShareLinksBundle\Infrastructure\Doctrine\DbalVisitStore;
use Phil\ShareLinksBundle\Infrastructure\Http\PasswordCookie;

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
        // The stores of the links, their visits and the salt of the day write through Doctrine DBAL.
        'allow' => ['^Doctrine\\\\DBAL\\\\.*'],
    ],
    'infection' => [
        'mutators' => [
            // COALESCE(SUM()) and COUNT() always give a number: the exception only says what else would be wrong.
            'Throw_' => [
                'ignore' => [DbalVisitStore::class.'::number'],
            ],
            // PDO gives the count of rows as an integer; DBAL types it int|numeric-string for other drivers.
            'CastInt' => [
                'ignore' => [DbalVisitStore::class.'::increment'],
            ],
            // A box of exactly the nonce and the tag holds an empty text, which never starts with the id of a link.
            'LessThan' => [
                'ignore' => [PasswordCookie::class.'::open'],
            ],
        ],
    ],
    'fuzz' => [
        // Any password cookie or readable prefix: no password from a cookie not sealed for the link, no error.
        'targets' => [
            'share-links-bundle-cookie' => 'tests/Fuzz/cookie.php',
        ],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    'psalm' => [
        'suppress' => [
            // request_host: the links are on subscriptions.public_origin; without it, they take the router's host only
            // where framework.trusted_hosts bounds it, the bundle refusing to boot in prod otherwise (LinkOrigin).
            'TaintedCustom' => ['src/Infrastructure/Subscription/SubscriptionMailer.php'],
        ],
    ],
    'docs' => ['public' => true, 'translations' => 'blocking'],
];
