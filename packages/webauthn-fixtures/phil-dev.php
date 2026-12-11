<?php

declare(strict_types=1);

use Phil\WebauthnFixtures\OpenSsl;

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'docs' => [
        // The terms of WebAuthn, COSE and CBOR the documentation quotes.
        'words' => ['webauthn', 'COSE', 'SPKI', 'CBOR', 'authentificateur', 'authentificateurs'],
    ],
    'infection' => [
        'mutators' => [
            // OpenSsl calls OpenSSL and checks for its failures, which no test can provoke; it decides nothing else.
            'global-ignore' => [OpenSsl::class],
            // OpenSSL 3 makes RSA keys of 2048 bits when no size is given, and makes 2049 bits into 2048: leaving the size
            // out, or adding one to it, makes the same key. Taking one away makes a key PublicKey refuses.
            'ArrayItemRemoval' => [
                'ignoreSourceCodeByRegex' => ['.*: \[\'private_key_bits\' => 2048\]\);.*'],
            ],
            'IncrementInteger' => [
                'ignoreSourceCodeByRegex' => ['.*: \[\'private_key_bits\' => 2048\]\);.*'],
            ],
            // OpenSSL drops the leading zero bytes of a P-256 coordinate about once in 256 keys: padding to 31 bytes
            // differs from padding to 32 only for such a key, which a test cannot ask OpenSSL for.
            'DecrementInteger' => [
                'ignoreSourceCodeByRegex' => ['.*str_pad\(\$x, 32, .*'],
            ],
        ],
    ],
];
