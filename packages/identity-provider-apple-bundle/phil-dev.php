<?php

declare(strict_types=1);

use Phil\IdentityProviderAppleBundle\Application\AppleKeys;
use Phil\IdentityProviderAppleBundle\Infrastructure\Signing\PemTeamKey;

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'deptrac' => [
        // Apple's ID tokens and notifications are verified by web-token/jwt-library (EH-1), from the application layer
        // only: the domain keeps no dependency on it. The PSR logger is of the default, which another package's own
        // layer takes it out of: the sign-in logs why it refused, and Apple's keys when they are served stale.
        'allow' => ['^Jose\\\\.*', '^Psr\\\\Log\\\\LoggerInterface$'],
    ],
    'docs' => ['public' => true, 'translations' => 'blocking', 'words' => ['PKCE', 'authentificateurs', 'intersite']],
    'phpstan' => [
        // The fuzz targets run inside nikic/php-fuzzer, which gives them `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
    ],
    'infection' => [
        'mutators' => [
            // A set never read is due whatever its age: without the early `true`, the age counted from a null time is
            // the whole clock, past the hour, and gives `true` as well.
            'ReturnRemoval' => ['ignore' => [AppleKeys::class.'::isDue']],
            // openssl_sign() fills the signature exactly when it succeeds, and openssl_pkey_get_details() gives the
            // curve of an elliptic key only: the type checks after them only tell PHPStan, and joining them by `&&`
            // or `||` refuses the same keys.
            'LogicalOr' => ['ignore' => [PemTeamKey::class.'::sign']],
            'LogicalAnd' => ['ignore' => [PemTeamKey::class.'::isP256']],
        ],
    ],
    'fuzz' => [
        // The claims of Apple's ID tokens and the body of its notifications, on JSON nobody wrote, from the seeds of
        // tests/Fuzz/corpus/<target>.
        'targets' => [
            'apple-claims' => 'tests/Fuzz/apple-claims.php',
        ],
    ],
];
