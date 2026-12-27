<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests', 'config'],
    'deptrac' => [
        // The page is read with the DOM of PHP and drawn with Twig, in the infrastructure only.
        'allow' => ['^Dom\\\\.*', '^Twig\\\\.*'],
        'layers' => [
            'PhilTranslationUi' => '^Phil\\\\TranslationUi\\\\(?!Infrastructure\\\\).*',
            'PhilTranslationUiInfrastructure' => '^Phil\\\\TranslationUi\\\\Infrastructure\\\\.*',
        ],
        'ruleset' => [
            // It is an interface to phil/translation-bundle, and works with its texts everywhere.
            'PhilTranslationUi' => ['DefaultAllowed', 'PhilTranslationBundleDomain', 'PhilTranslationBundleApplication', 'PhilTranslationMemory', 'PhilUjo'],
            'PhilTranslationUiInfrastructure' => ['PhilTranslationUi', 'DefaultAllowed', 'PhilTranslationBundleDomain', 'PhilTranslationBundleApplication', 'PhilTranslationBundleInfrastructure', 'PhilTranslationMemory', 'PhilUjo', 'AllowedDom', 'AllowedTwig'],
        ],
    ],
    'infection' => [
        'mutators' => [
            // PHPStan does not know that a usable segment has a target, that the digit is an integer, that a page has a body,
            // nor that ICU takes a number written as text.
            'CastFloat' => ['ignoreSourceCodeByRegex' => ['.*\\[\\(float\\) \\$number\\], \\$language.*']],
            'CastInt' => ['ignoreSourceCodeByRegex' => ['.*\\(int\\) hexdec\\(.*']],
            'CastString' => ['ignoreSourceCodeByRegex' => ['.*\\(string\\) \\$(segment|inherited)->target.*', '.*\\$document->body\\?->innerHTML.*']],
            'LogicalOr' => ['ignoreSourceCodeByRegex' => ['if \\(!\\$node instanceof Text \\|\\| .*']],
            'NullSafeMethodCall' => ['ignoreSourceCodeByRegex' => ['.*(parentElement|parentNode|body|array_first\\(\\$readings\\))\\?->.*']],
            'NullSafePropertyCall' => ['ignoreSourceCodeByRegex' => ['.*\\$document->body\\?->innerHTML.*']],
            // A content that is found has a language to read it in: the number is never missing.
            'DecrementInteger' => ['ignoreSourceCodeByRegex' => ['\\$total = array_first\\(.*', '.*int \\$(from|skip) = 0.*']],
            'IncrementInteger' => ['ignoreSourceCodeByRegex' => ['\\$total = array_first\\(.*']],
            // The keys only matter to PHPStan, which asks for a list; a catalogue holds texts alone.
            'UnwrapArrayFilter' => ['ignoreSourceCodeByRegex' => ['.*->all\\(\\$domain\\), is_string\\(\\.\\.\\.\\).*']],
            'UnwrapArrayValues' => ['ignoreSourceCodeByRegex' => ['.*array_values\\(\\$records\\).*']],
            // The key of a message comes from its identifier, whatever its format; the reference of a domain is refused or not
            // whatever the order of its parts.
            'FalseValue' => ['ignoreSourceCodeByRegex' => ['.*\\$this->block\\(\\$id, \\$catalogue->get\\(\\$id, \\$domain\\), false\\).*']],
            'Concat' => ['ignoreSourceCodeByRegex' => ['SiteDocument::assertReference\\(self::PREFIX.*']],
        ],
    ],
    'twig' => ['paths' => ['templates']],
    'docs' => ['public' => true, 'translations' => 'blocking', 'words' => ['OQLF', 'WCAG', 'XLIFF']],
];
