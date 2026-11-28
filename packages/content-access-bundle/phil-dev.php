<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'deptrac' => [
        // The suggested packages: the subscriptions in Integration, Twig in Infrastructure/Twig, both wired by the bundle
        // class only when installed.
        'integrations' => ['Integration', 'Infrastructure/Twig'],
    ],
    'infection' => [
        'mutators' => [
            // `array_slice` renumbers the list, and so does the viewer: the keys of the filtered roles reach no one.
            'UnwrapArrayValues' => [
                'ignoreSourceCodeByRegex' => ['.*\\$roles = array_values\\(array_filter\\(.*'],
            ],
        ],
    ],
    'docs' => ['public' => true, 'translations' => 'blocking', 'words' => ['UJO']],
];
