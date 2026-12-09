<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'deptrac' => [
        // The DOM extension of PHP 8.4, whose Dom\HTMLDocument reads the page of a site without network access to find
        // its rel="me" link back. Listed here, it leaves the default of the other packages.
        'allow' => ['^Dom\\\\.*'],
    ],
    'phpstan' => [
        // The fuzz targets run inside nikic/php-fuzzer, which gives them `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
    ],
    'fuzz' => [
        // Pages nobody wrote, searched for a link back; and domains, TXT records and files nobody wrote, read as a proof.
        // phil-dev keys the targets of every package by name: these carry the package's, so as not to replace another's.
        'targets' => [
            'verification-rel-me' => 'tests/Fuzz/verification-rel-me.php',
            'verification-domain-proof' => 'tests/Fuzz/verification-domain-proof.php',
        ],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    'docs' => [
        'public' => true,
        'translations' => 'blocking',
        // The two forums the documentation names for their robot accounts, and the French of the one who revoked a mark.
        'words' => ['Lemmy', 'Mbin', 'révocateur'],
    ],
];
