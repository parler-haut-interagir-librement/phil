<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests', 'config'],
    'deptrac' => [
        // The store and its schema read and write through Doctrine DBAL.
        'allow' => ['^Doctrine\\\\DBAL\\\\.*'],
    ],
    'infection' => [
        'mutators' => [
            // The float and integer nodes typed the limits before phil/safe-http checks them: the fallbacks are never
            // taken, and an int reaches a float parameter as the same number with or without its cast.
            'CastFloat' => ['ignoreSourceCodeByRegex' => ['.*is_numeric\\(\\$http\\[\'(timeout|max_duration)\'\\]\\).*']],
            'OneZeroFloat' => ['ignoreSourceCodeByRegex' => ['.*is_numeric\\(\\$http\\[\'(timeout|max_duration)\'\\]\\).*']],
            'IncrementInteger' => ['ignoreSourceCodeByRegex' => ['.*is_int\\(\\$http\\[\'(max_bytes|max_redirects)\'\\]\\).*']],
            'DecrementInteger' => ['ignoreSourceCodeByRegex' => ['.*is_int\\(\\$http\\[\'(max_bytes|max_redirects)\'\\]\\).*']],
        ],
    ],
    'twig' => ['paths' => ['templates']],
    'docs' => ['public' => true, 'translations' => 'blocking'],
];
