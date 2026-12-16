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
            // The longest phrase only bounds how many words are tried at once: trying one more, or a phrase of no
            // words, finds no word the lexicon has and reads the same tokens.
            'IncrementInteger' => ['ignoreSourceCodeByRegex' => [
                '.*\\$longest = 1;.*',
                '.*\\$longest = max\\(\\$longest, substr_count\\(\\$folded, \' \'\\) \\+ 1\\);.*',
            ]],
            'GreaterThan' => ['ignoreSourceCodeByRegex' => ['.*\\$length > 0; --\\$length\\) \\{.*']],
            // preg_replace() fails only on a pattern that does not compile or on text that is not UTF-8, which the
            // tokenizer refuses first: the cast only gives the type a string.
            // A phrase without an interval has no end that could share the day of its start: the flag is never read.
            'FalseValue' => ['ignoreSourceCodeByRegex' => ['.*new Phrase\\(self::expression\\(\\$tokens\\), null, false\\);.*']],
            'CastString' => ['ignoreSourceCodeByRegex' => ['.*\\(string\\) preg_replace\\(.*']],
        ],
    ],
    'fuzz' => [
        // Any text read in French and in English: refused with its reason, or read into a period that ends after it
        // starts, says its question, and is stored and read back the same once confirmed.
        'targets' => [
            'read' => 'tests/Fuzz/read.php',
        ],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    'docs' => ['public' => true, 'translations' => 'blocking'],
];
