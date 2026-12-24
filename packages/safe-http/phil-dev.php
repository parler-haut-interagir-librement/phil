<?php

declare(strict_types=1);

use Phil\SafeHttp\HtmlGuard;
use Phil\SafeHttp\SafeHttpClient;
use Phil\SafeHttp\TreeCost;

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    // The package is released from its own repository: its CHANGELOG uses every section.
    'docs' => ['public' => true, 'translations' => 'blocking'],
    'phpstan' => [
        // The fuzz targets run inside nikic/php-fuzzer, which gives them `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
    ],
    'deptrac' => [
        // The core of PHP outside the default: the WHATWG parser of the URI extension resolves a redirect's address
        // against the one that answered, before phil/url checks it.
        'ruleset' => [
            'PhilSafeHttp' => ['DefaultAllowed', 'PhilUrl', 'Forbidden'],
        ],
    ],
    'fuzz' => [
        // The guard of the first address and of each redirect, on addresses nobody wrote, the bounded reader of a request
        // body, on ceilings, lengths and bodies nobody wrote, and the wait read from a Retry-After nobody wrote, from the
        // seeds of tests/Fuzz/corpus/<target>.
        'targets' => [
            'safe-http-addresses' => 'tests/Fuzz/safe-http-addresses.php',
            // The guard of the pages, whose accepted trees are built and measured.
            'safe-http-html-guard' => 'tests/Fuzz/safe-http-html-guard.php',
            'safe-http-request-body' => 'tests/Fuzz/safe-http-request-body.php',
            'safe-http-retry-after' => 'tests/Fuzz/safe-http-retry-after.php',
        ],
    ],
    'infection' => [
        // The tests of HtmlGuard read some 500 pages, slower under a coverage driver than the default 10 seconds.
        'timeout' => 40,
        'mutators' => [
            // preg_replace answers null only when PCRE gives up (backtrack or JIT stack limit); the patterns are possessive
            // and linear, so no address reaches that: the cast to string only satisfies the type of mb_substr.
            'CastString' => [
                'ignoreSourceCodeByRegex' => ['\\$shown = \\(string\\) preg_replace\\(.*'],
            ],
            // The time left is a float of nanoseconds read twice from the clock: it is never exactly 0 where a
            // read follows the deadline, so `<=` and `<` cannot be told apart.
            'LessThanOrEqualTo' => [
                'ignoreSourceCodeByRegex' => ['if \\(\\$remaining <= 0\\) \\{'],
            ],
            // The same for a wait against the time left: a wait exactly equal to it never happens.
            'GreaterThanOrEqualTo' => [
                'ignoreSourceCodeByRegex' => ['if \\(\\$wait >= \\(\\$deadline - hrtime\\(true\\)\\) / 1e9\\) \\{'],
            ],
            // Symfony's NoPrivateNetworkHttpClient reads this option to follow redirects itself, then hands 0 to the
            // client it wraps: the mock only ever sees 0, and the redirects followed here are counted by the tests.
            // The IPv6 lookup of SystemResolver: no host resolves to an IPv6 address alone without a network, so its
            // first record cannot be told from the second by a unit test.
            'IncrementInteger' => [
                'ignoreSourceCodeByRegex' => ["'max_redirects' => 0,", '\\$ipv6 = \\\\is_array\\(\\$records\\) .*'],
            ],
            // The same lookup: only an IPv6 answer tells the address from null.
            'Ternary' => [
                'ignoreSourceCodeByRegex' => ['\\$ipv6 = \\\\is_array\\(\\$records\\) .*', 'return \\\\is_string\\(\\$ipv6\\) \\? \\$ipv6 : null;'],
            ],
            // Symfony's NoPrivateNetworkHttpClient answers with an AsyncResponse, which keeps this option for itself and
            // always hands `false` to the client it wraps: the body is read here chunk by chunk, so whether that response
            // also keeps a copy only changes the memory it holds.
            'FalseValue' => [
                'ignoreSourceCodeByRegex' => ["'buffer' => false,"],
            ],
            // The search of the stop mark starts one byte before the earliest place where a mark can newly end: a
            // start one byte earlier finds the same marks, as a mark that ended earlier already stopped the read.
            'DecrementInteger' => [
                'ignoreSourceCodeByRegex' => ['.*stripos\\(\\$body, \\$mark, max\\(0, .*'],
            ],
            'Plus' => [
                'ignoreSourceCodeByRegex' => ['.*stripos\\(\\$body, \\$mark, max\\(0, .*'],
            ],
            // The lists of names and of characters are joined, then searched for one of them: their order changes nothing.
            'Concat' => [
                'ignore' => [HtmlGuard::class.'::readTag', HtmlGuard::class.'::afterValue', TreeCost::class.'::start', TreeCost::class.'::open', TreeCost::class.'::mayCloseBlocks', TreeCost::class.'::scopeOf'],
            ],
            // The open elements are kept by their number, and only the keys are read.
            'TrueValue' => [
                'ignore' => [TreeCost::class.'::open'],
            ],
            // A formatting element is neither a special element, a barrier nor a cell: it never equals one of them.
            'GreaterThan' => [
                'ignoreSourceCodeByRegex' => ['\\$inside = .*', 'if \\(\\$inside < self::ADOPTION_ROUNDS && .*'],
            ],
            // A cancelled response yields no more chunk: `continue` ends the loop as `break` does.
            'Break_' => [
                'ignore' => [SafeHttpClient::class.'::read'],
            ],
        ],
    ],
];
