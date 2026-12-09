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
        // The terms of WebAuthn, COSE and CBOR the documentation quotes, and the French of fuzzing.
        'words' => ['webauthn', 'rpId', 'COSE', 'SPKI', 'CBOR', 'AAGUID', 'clientDataJSON', 'authenticatorData', 'hwk', 'swk', 'authentificateur', 'authentificateurs', 'fuzzés', 'fuzzées'],
    ],
    'phpstan' => [
        // The fuzz targets run inside nikic/php-fuzzer, which gives them `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
    ],
    'fuzz' => [
        // Keys, CBOR, client data and authenticator data nobody wrote, from the seeds of tests/Fuzz/corpus/<target>.
        'targets' => [
            'webauthn-cbor' => 'tests/Fuzz/webauthn-cbor.php',
            'webauthn-cose' => 'tests/Fuzz/webauthn-cose.php',
            'webauthn-authenticator-data' => 'tests/Fuzz/webauthn-authenticator-data.php',
            'webauthn-client-data' => 'tests/Fuzz/webauthn-client-data.php',
        ],
    ],
];
