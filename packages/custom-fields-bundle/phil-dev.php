<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'deptrac' => [
        // The suggested packages: Twig in Infrastructure/Twig and the Console in Infrastructure/Console, both wired by
        // the bundle class only when installed.
        'integrations' => ['Infrastructure/Twig', 'Infrastructure/Console'],
    ],
    'infection' => [
        'mutators' => [
            // Kits::fieldSet() only searches the categories and the chosen names, with array_intersect() and in_array(),
            // and the FieldSet it builds files its fields and relations by their own keys: the keys of these lists are
            // never read, array_values() only keeps the list type the library declares.
            'UnwrapArrayValues' => [
                'ignoreSourceCodeByRegex' => [
                    '.*->fieldSet\\(array_values\\(\\$categories\\), array_values\\(\\$chosen\\)\\);.*',
                    '.*\\$this->kits->fieldSet\\(\\$categories, array_values\\(\\$this->fields->fields\\).*',
                ],
            ],
        ],
    ],
    'docs' => ['public' => true, 'translations' => 'blocking'],
];
