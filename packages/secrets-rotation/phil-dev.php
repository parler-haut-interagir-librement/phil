<?php

declare(strict_types=1);

use Phil\SecretsRotation\Generator\RandomText;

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
    'infection' => [
        'mutators' => [
            // The text is cut from base64 of as many random bytes as characters asked, a third longer: cut from its
            // second character, it is as long and as random.
            'IncrementInteger' => ['ignore' => [RandomText::class.'::generate']],
        ],
    ],
    'fuzz' => [
        // A stored key ring document, read strictly, written back the same.
        'targets' => ['key-ring-document' => 'tests/Fuzz/key-ring-document.php'],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    'docs' => [
        'public' => true,
        'translations' => 'blocking',
        // The MAC class name, and the English and French words of replayable steps and re-encryption.
        'words' => ['Hmac', 'replayable', 'rejouable', 'rejouables', 'rechiffrement', 'rechiffrées', 'cryptographiquement'],
    ],
];
