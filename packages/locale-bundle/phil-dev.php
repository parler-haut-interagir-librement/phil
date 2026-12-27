<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests', 'config', 'translations'],
    'deptrac' => [
        // The directories that use a package the application may not have.
        'integrations' => ['Infrastructure/Doctrine', 'Infrastructure/Privacy', 'Infrastructure/Security'],
    ],
    'twig' => ['paths' => ['templates']],
    'docs' => [
        'translations' => 'blocking',
        // The Unicode Common Locale Data Repository, by its initials.
        'words' => ['CLDR'],
    ],
    'infection' => [
        'mutators' => [
            // The account is null without a store, which PHPStan cannot follow from one method to the other.
            'NullSafeMethodCall' => [
                'ignoreSourceCodeByRegex' => [
                    '.*\\$this->locales\\?->(localeOf|save)\\(.*',
                ],
            ],
            // The router names its parameters with text, and a configuration of anything but text is refused before:
            // the cast and the filters only serve the types PHPStan reads.
            'CastString' => [
                'ignoreSourceCodeByRegex' => [
                    '\\$parameters\\[\\(string\\) \\$name\\] = \\$value;',
                ],
            ],
            'UnwrapArrayFilter' => [
                'ignoreSourceCodeByRegex' => [
                    '.*array_filter\\(\\$(enabled|sources|routes|locales), is_string\\(\\.\\.\\.\\)\\).*',
                ],
            ],
        ],
    ],
];
