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
        // The terms of WebAuthn, COSE and the sudo mode the documentation quotes, and the French of fuzzing.
        'words' => ['webauthn', 'rpId', 'COSE', 'SPKI', 'clientDataJSON', 'authenticatorData', 'userHandle', 'rawId', 'hwk', 'swk', 'mfa', 'sudo', 'CBOR', 'authentificateur', 'fuzzés', 'fuzzées'],
    ],
    'phpstan' => [
        // The fuzz targets run inside nikic/php-fuzzer, which gives them `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
    ],
    'infection' => [
        'mutators' => [
            // A time read from a string checked as 1 to 19 digits: PHP subtracts "1764928800" as 1764928800, with or
            // without the cast, which PHPStan asks for.
            'CastInt' => [
                'ignoreSourceCodeByRegex' => [
                    '.*\$age = \$this->now\(\) - \(int\) \$stored\[0\];.*',
                ],
            ],
            // LockedStore releases its lock in a finally; with autoRelease, the destructor finds it released and does
            // nothing more.
            'FalseValue' => [
                'ignoreSourceCodeByRegex' => [
                    '.*\$lock = \$this->locks->createLock\(.*autoRelease: false\);.*',
                ],
            ],
        ],
    ],
    'fuzz' => [
        // Browser answers and public keys nobody wrote, from the seeds of tests/Fuzz/corpus/<target>.
        'targets' => [
            'webauthn-step-up-assertion' => 'tests/Fuzz/webauthn-step-up-assertion.php',
            'webauthn-step-up-cose' => 'tests/Fuzz/webauthn-step-up-cose.php',
        ],
    ],
];
