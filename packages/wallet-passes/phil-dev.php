<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'deptrac' => [
        // Two layers: the library, and src/Test, the contract tests published for the registries of other packages,
        // which is test code and sees PHPUnit, a development requirement. The library signs its tokens with
        // web-token/jwt-library, and sees phil/safe-http and phil/url.
        'allow' => ['^Jose\\\\.*'],
        'layers' => [
            'PhilWalletPasses' => '^Phil\\\\WalletPasses\\\\(?!Test\\\\).*',
            'PhilWalletPassesTest' => '^Phil\\\\WalletPasses\\\\Test\\\\.*',
        ],
        'ruleset' => [
            'PhilWalletPasses' => ['DefaultAllowed', 'AllowedJose', 'PhilSafeHttp', 'PhilUrl'],
            'PhilWalletPassesTest' => ['PhilWalletPasses', 'DefaultAllowed', 'Forbidden'],
        ],
    ],
    'infection' => [
        // The assertions of the contract tests are test code: only a broken registry shows that one is weakened.
        'excludes' => ['Test'],
    ],
    'docs' => [
        'translations' => 'blocking',
        'words' => ['VoiceOver', 'TalkBack', 'WWDR'],
    ],
];
