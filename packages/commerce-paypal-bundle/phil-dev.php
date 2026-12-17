<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'docs' => [
        'public' => true,
        'translations' => 'blocking',
        // The processor's name as its package writes it, a chargeback reversed, and the fuzzing the status table names.
        'words' => ['paypal', 'contrepassation', 'fuzzé'],
    ],
    'deptrac' => [
        // The PSR logger is of the default; another package lists it as a layer of its own, which takes it out of the
        // default for the others: the PayPal client logs the calls PayPal could not answer or refused, to a NullLogger
        // when none is given.
        'allow' => ['^Psr\\\\Log\\\\LoggerInterface$', '^Psr\\\\Log\\\\NullLogger$'],
    ],
    'phpstan' => [
        // The fuzz target runs inside nikic/php-fuzzer, which gives it `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
    ],
    'infection' => [
        'mutators' => [
            // A value PayPal writes with a trailing line feed is refused once more by Money::ofDecimal(), whose shape
            // ends at the end of the string: it gives no amount either way.
            'PregMatchRemoveFlags' => ['ignoreSourceCodeByRegex' => ['.*preg_match\\(\'/\\^\\\\d\\{1,15\\}.*']],
        ],
    ],
    'fuzz' => [
        // Webhook bodies nobody wrote, read as events and interpreted, from the seeds of tests/Fuzz/corpus/<target>.
        'targets' => [
            'commerce-paypal-notifications' => 'tests/Fuzz/commerce-paypal-notifications.php',
        ],
    ],
];
