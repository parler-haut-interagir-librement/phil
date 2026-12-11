<?php

declare(strict_types=1);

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
    'fuzz' => [
        // The first bytes of an upload, read under each name: refused with null alone, never with an error.
        'targets' => [
            'document-preview-format' => 'tests/Fuzz/format-sniffer.php',
            // The header of a page image: a size read for a PNG or a JPEG, null for anything else, never an error.
            'document-preview-image-size' => 'tests/Fuzz/image-size.php',
        ],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    'deptrac' => [
        // The renderer, the previews and their stores are plain PHP; only the Gotenberg generator, an optional part,
        // sees the client of phil/paged-media, which the package suggests rather than requires.
        'layers' => [
            'PhilDocumentPreview' => '^Phil\\\\DocumentPreview\\\\(?!Gotenberg\\\\).*',
            'PhilDocumentPreviewGotenberg' => '^Phil\\\\DocumentPreview\\\\Gotenberg\\\\.*',
        ],
        'ruleset' => [
            'PhilDocumentPreview' => ['DefaultAllowed'],
            'PhilDocumentPreviewGotenberg' => ['PhilDocumentPreview', 'PhilPagedMediaGotenberg', 'DefaultAllowed'],
        ],
    ],
    'js' => ['paths' => ['assets', 'tests/js']],
    'docs' => [
        'public' => true,
        'translations' => 'blocking',
        'words' => ['DOCX', 'ODT', 'ODF', 'Gotenberg', 'PDF.js', 'mimetype', 'giga', 'LibreOffice', 'importmap', 'dpi'],
    ],
];
