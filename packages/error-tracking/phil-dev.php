<?php

declare(strict_types=1);

/*
 * What phil/dev-tools reads of this package: its paths and its exceptions to the shared configurations.
 */
return [
    'paths' => ['src', 'tests'],
    'infection' => [
        'mutators' => [
            // preg_replace() gives null only when PCRE fails, which these patterns on a string never do: the cast only
            // gives the type a string.
            'CastString' => ['ignoreSourceCodeByRegex' => ['.*\\$text = \\(string\\) preg_replace\\(\\[']],
        ],
    ],
    'docs' => ['public' => true],
];
