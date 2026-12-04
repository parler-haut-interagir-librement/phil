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
    'infection' => [
        'mutators' => [
            // The list is only read with isset(), which holds for a false value as for a true one.
            'TrueValue' => ['ignoreSourceCodeByRegex' => ['.*\\$revoked\\[\\$credentialId\\] = true;.*']],
        ],
    ],
    'fuzz' => [
        // The ticket payload and code readers, and the room code reader, on any bytes.
        'targets' => [
            'ticket' => 'tests/Fuzz/ticket.php',
            'room-code' => 'tests/Fuzz/room-code.php',
        ],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    'docs' => ['public' => true, 'translations' => 'blocking', 'words' => ['checkin', 'fuzzé', 'HKDF', 'libsodium', 'passback']],
];
