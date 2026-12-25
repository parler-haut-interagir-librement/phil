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
    'infection' => [
        'mutators' => [
            // Lists already, whose items are only replaced or added after the last: `array_values` tells it to the types.
            'UnwrapArrayValues' => [
                'ignoreSourceCodeByRegex' => [
                    '.*array_values\\(\\$(groups|attributions)\\), .*',
                    'return array_values\\(\\$found\\);',
                ],
            ],
            // A role without words of its own has a code: `Role` is only made with one or the other.
            'NullSafePropertyCall' => ['ignoreSourceCodeByRegex' => ['.*: \\$role->relator\\?->value, \\$credit->roles\\).*']],
        ],
    ],
    'fuzz' => [
        // The stored form, read strictly: refused with InvalidCredits alone, or written, read and published again.
        'targets' => ['credits-json' => 'tests/Fuzz/credits-json.php'],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    'deptrac' => [
        // The library knows how a work was made; only the translation adapter knows the translation bundle, which the
        // application may not have.
        'layers' => [
            'PhilCredits' => '^Phil\\\\Credits\\\\(?!Translation\\\\).*',
            'PhilCreditsTranslation' => '^Phil\\\\Credits\\\\Translation\\\\.*',
        ],
        'ruleset' => [
            'PhilCredits' => ['DefaultAllowed', 'PhilCreationDisclosure'],
            'PhilCreditsTranslation' => ['PhilCredits', 'DefaultAllowed', 'PhilTranslationBundleApplication'],
        ],
    ],
    'docs' => ['public' => true, 'translations' => 'blocking', 'words' => ['EPUB', 'MARC', 'schema.org']],
];
