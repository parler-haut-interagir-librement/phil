<?php

declare(strict_types=1);

/*
 * What phil/dev-tools reads of this package: its paths and its exceptions to the shared configurations.
 */
return [
    'paths' => ['src', 'tests'],
    'deptrac' => [
        // Two layers rather than those of a bundle: the bundle and its Twig functions, which read phil/url, and
        // phil/structured-data when it is installed, for the ImageObject of an image, and phil/almanac, for the days of the
        // holidays of the seasonal decor; and
        // src/Test, the browser test case and the page of recipes published for the browser suites of other kits, which
        // is test code: it sees PHPUnit, the WebDriver Panther drives and Twig, all development requirements, as the
        // infrastructure of a bundle sees what it integrates.
        'layers' => [
            'PhilUxKit' => '^Phil\\\\UxKitBundle\\\\(?!Test\\\\).*',
            'PhilUxKitTest' => '^Phil\\\\UxKitBundle\\\\Test\\\\.*',
        ],
        'ruleset' => [
            'PhilUxKit' => ['DefaultAllowed', 'Forbidden', 'PhilUrl', 'PhilStructuredData', 'PhilAlmanac'],
            'PhilUxKitTest' => ['DefaultAllowed', 'Forbidden'],
        ],
    ],
    'docs' => ['public' => true, 'words' => ['Sparkline', 'chromedriver', 'importmap', 'WCAG', 'seedable', 'IPTC', 'lightbox', 'lightboxes', 'CSSOM', 'LiipImagine']],
    'infection' => [
        'mutators' => [
            // zlib writes the same bytes at levels 8 and 9 for images as small as references: the level asked is the
            // highest, which a test of the bytes cannot tell from the next one down.
            'DecrementInteger' => [
                'ignoreSourceCodeByRegex' => ['imagepng\\(\\$image, null, 9\\);'],
            ],
            // An argument of IS_ARRAY is always an array: the cast only types it.
            'CastArray' => [
                'ignoreSourceCodeByRegex' => ['foreach \\(\\(array\\) \\$input->getArgument\\(\'paths\'\\) as \\$path\\) \\{'],
            ],
            // A template the command has just listed reads: the cast only types the failure that cannot happen. A
            // blanking returns null only when PCRE fails, which the next match reads as an empty template, cast or not.
            'CastString' => [
                'ignoreSourceCodeByRegex' => [
                    '\\$template = \\(string\\) file_get_contents\\(\\$file\\);',
                    '\\$masked = \\(string\\) preg_replace_callback\\(.+, \\$this->blank\\(\\.\\.\\.\\), \\$(template|masked)\\);',
                    // Three fixed patterns on the code of an example: null only when PCRE fails.
                    '\\$written = \\(string\\) preg_replace\\(.+;',
                    '\\$code = \\(string\\) preg_replace\\(.+;',
                    'return null === \\$this->translationDomain \\? \\$code : \\(string\\) preg_replace\\(.+;',
                ],
            ],
        ],
    ],
    'phpstan' => [
        // La dette de phil/dev-tools v2 : ce que ses règles relèvent et qui reste à corriger.
        'ignoreErrors' => [
            // à corriger : API dépréciée de Symfony à remplacer.
            [
                'identifier' => 'return.deprecatedInterface',
                'path' => 'tests/Functional/App/TestKernel.php',
                'count' => 1,
            ],
            [
                'identifier' => 'return.deprecatedInterface',
                'path' => 'tests/Functional/App/LiipImagineKernel.php',
                'count' => 1,
            ],
        ],
    ],
];
