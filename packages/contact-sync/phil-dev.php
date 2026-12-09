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
        // The terms of WebDAV and vCard the documentation quotes, the servers it names, and the French of fuzzing.
        'words' => ['multiget', 'getetag', 'multistatus', 'propstat', 'etag', 'vcf', 'bday', 'impp', 'Radicale', 'Nextcloud', 'Fastmail', 'JMAP', 'fuzzés', 'fuzzées'],
    ],
    'deptrac' => [
        // The DOM extension of PHP 8.4, whose Dom\XMLDocument reads the WebDAV answers without network access. Listed
        // here, it leaves the default of the other packages, which list it too when they use it.
        'allow' => ['^Dom\\\\.*'],
    ],
    'phpstan' => [
        // The fuzz targets run inside nikic/php-fuzzer, which gives them `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
    ],
    'fuzz' => [
        // vCards and WebDAV answers nobody wrote, from the seeds of tests/Fuzz/corpus/<target>.
        'targets' => [
            'contact-sync-vcard' => 'tests/Fuzz/contact-sync-vcard.php',
            'contact-sync-answers' => 'tests/Fuzz/contact-sync-answers.php',
        ],
    ],
];
