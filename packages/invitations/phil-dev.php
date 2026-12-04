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
        // The core is plain PHP on phil/access-links and phil/url; the DBAL store is the adapter that alone sees
        // Doctrine DBAL.
        'allow' => ['^Doctrine\\\\DBAL\\\\.*'],
        'layers' => [
            'PhilInvitations' => '^Phil\\\\Invitations\\\\(?!Dbal\\\\).*',
            'PhilInvitationsAdapter' => '^Phil\\\\Invitations\\\\Dbal\\\\.*',
        ],
        'ruleset' => [
            'PhilInvitations' => ['DefaultAllowed', 'PhilUrl', 'PhilAccessLinks'],
            'PhilInvitationsAdapter' => ['PhilInvitations', 'PhilAccessLinks', 'DefaultAllowed', 'AllowedDoctrineDBAL', 'Forbidden'],
        ],
    ],
    'infection' => [
        'mutators' => [
            // The groups and the domains are only kept as keys, then read with isset() and array_keys(): a false value holds
            // for a true one.
            'TrueValue' => [
                'ignoreSourceCodeByRegex' => [
                    '.*\\$seen\\[\\$group\\] = true;.*',
                    '.*\\$domains\\[EmailAddress::domain\\(\\$domain\\)\\] = true;.*',
                ],
            ],
            // An invitation is revoked or declined only while it is not: the two values are never both set, and which one
            // `??` keeps reads the same.
            'Coalesce' => [
                'ignoreSourceCodeByRegex' => [
                    '.*\\$revokedAt \\?\\? \\$invitation->revokedAt,.*',
                    '.*\\$declinedAt \\?\\? \\$invitation->declinedAt,.*',
                ],
            ],
            // phil/url refuses every domain with a space of any script, and any byte that is not UTF-8, as the pattern does
            // with its `u` flag: the flag only refuses sooner, with the same message. The final slash of the address given to
            // phil/url leaves its host unchanged.
            'PregMatchRemoveFlags' => ['ignoreSourceCodeByRegex' => ['.*1 === preg_match\\(\'#\\[/.*']],
            'ConcatOperandRemoval' => ['ignoreSourceCodeByRegex' => ['.*Url::fromString\\(\'https://\'\\.\\$domain\\.\'/\'\\).*']],
        ],
    ],
    'fuzz' => [
        // The email address reader, on any bytes.
        'targets' => [
            'email-address' => 'tests/Fuzz/email-address.php',
        ],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    'docs' => ['public' => true, 'translations' => 'blocking', 'words' => ['HMAC', 'Punycode']],
];
