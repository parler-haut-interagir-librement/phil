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
        // The MAC of Stripe's signatures, and the Canadian debit network its readers take.
        'words' => ['HMAC', 'Interac', 'rétrofacturation'],
    ],
    'deptrac' => [
        // The PSR logger is of the default; another package lists it as a layer of its own, which takes it out of the
        // default for the others: the Stripe client logs the calls Stripe could not answer or refused, to a NullLogger
        // when none is given.
        'allow' => ['^Psr\\\\Log\\\\LoggerInterface$', '^Psr\\\\Log\\\\NullLogger$'],
    ],
    'phpstan' => [
        // The fuzz target runs inside nikic/php-fuzzer, which gives it `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
    ],
    'infection' => [
        'mutators' => [
            // The payment method types are only searched with in_array(): a duplicate or a gap in the keys reads the same.
            'UnwrapArrayUnique' => ['ignoreSourceCodeByRegex' => ['.*\\$this->methods = array_values\\(array_unique\\(\\$methods\\)\\);.*']],
            'UnwrapArrayValues' => [
                'ignoreSourceCodeByRegex' => [
                    '.*\\$this->methods = array_values\\(array_unique\\(\\$methods\\)\\);.*',
                    // The secrets are only counted and walked.
                    '.*\\$secrets = array_values\\(array_filter\\(\\$secrets, .*',
                ],
            ],
            // The shape of a currency Stripe writes is checked once more by Currency::of(), which refuses every code it
            // does not know: a line feed, a letter before or after, gives no amount either way.
            'PregMatchRemoveCaret' => ['ignoreSourceCodeByRegex' => ['.*preg_match\\(\'/\\^\\[a-z\\]\\{3\\}\\$/D\', \\$currency\\).*']],
            'PregMatchRemoveDollar' => ['ignoreSourceCodeByRegex' => ['.*preg_match\\(\'/\\^\\[a-z\\]\\{3\\}\\$/D\', \\$currency\\).*']],
            // The items of a Stripe-Signature header are trimmed first: a value never ends with a line feed. The currency
            // falls to Currency::of() as above.
            'PregMatchRemoveFlags' => [
                'ignoreSourceCodeByRegex' => [
                    '.*preg_match\\(\'/\\^\\[a-z\\]\\{3\\}\\$/D\', \\$currency\\).*',
                    '.*preg_match\\(\'/\\^\\[1-9\\]\\\\d\\{0,11\\}\\$/D\', \\$value\\).*',
                    '.*preg_match\\(\'/\\^\\[0-9a-f\\]\\{64\\}\\$/D\', \\$value\\).*',
                ],
            ],
            // The timestamp is digits without a leading zero: compared and written as a string, it is the same number.
            'CastInt' => ['ignoreSourceCodeByRegex' => ['.*\\$timestamp = \\(int\\) \\$value;.*']],
        ],
    ],
    'fuzz' => [
        // Stripe-Signature headers and webhook bodies nobody wrote, verified, read and interpreted, from the seeds of
        // tests/Fuzz/corpus/<target>.
        'targets' => [
            'commerce-stripe-notifications' => 'tests/Fuzz/commerce-stripe-notifications.php',
        ],
    ],
];
