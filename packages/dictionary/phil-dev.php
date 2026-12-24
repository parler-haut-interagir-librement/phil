<?php

declare(strict_types=1);

use Phil\Dictionary\Hunspell\HunspellSpeller;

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
        'targets' => [
            // Any bytes typed as a word: kept as typed, corrected only by listed words within reach, never an error.
            'dictionary-spelling' => 'tests/Fuzz/spelling.php',
            // Any bytes as a pronunciation: refused only when not UTF-8, each stray sign named within its cluster.
            'dictionary-ipa' => 'tests/Fuzz/ipa.php',
            // Any bytes as a Hunspell affix file: read or refused with InvalidLexicalData, never another error.
            'dictionary-hunspell' => 'tests/Fuzz/hunspell.php',
            // Any bytes as a line of a Wiktextract dump: an entry linking to its page, or a rejection.
            'dictionary-wiktextract' => 'tests/Fuzz/wiktextract.php',
        ],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    'docs' => [
        'public' => true,
        'translations' => 'blocking',
        'words' => ['Wiktextract', 'Wiktionnaire', 'Hunspell', 'homographs', 'homographes', 'Valombre', 'dargon', 'Drakkar', 'avocat', 'STRASSE', 'straße', 'NOSUGGEST', 'FORBIDDENWORD', 'precomposed'],
    ],
    'infection' => [
        'mutators' => [
            // A blank word is refused before these lines, and Normalizer gives false only for invalid UTF-8, refused
            // too: the casts only give the type a string.
            'CastString' => [
                'ignoreSourceCodeByRegex' => [
                    '\\$firstLineOf\\[\\(string\\) WordForm::key\\(\\$word\\)\\] = \\$number;',
                    '\\$key = \\(string\\) WordForm::key\\(\\$word\\);',
                    '\\$decomposed = \\(string\\) Normalizer::normalize\\(.*',
                ],
            ],
            // An alias is a string of digits, which PHP subtracts from as the integer it spells.
            'CastInt' => [
                'ignoreSourceCodeByRegex' => ['\\? \\$aliases\\[\\(int\\) \\$field - 1\\] \\?\\? \\[\\]'],
            ],
            // Taking -1 characters reads the same empty addition as taking none: the rules match twice, alike.
            // The parts of a word are at even places: a step of one also tries the cuts, which nothing reaches, and a
            // place past the last one holds no part.
            'DecrementInteger' => [
                'ignoreSourceCodeByRegex' => [
                    'for \\(\\$taken = 0; \\$taken <=? \\$(length|longest); \\+\\+\\$taken\\) \\{',
                    'for \\(\\$(end|start) = 0; \\$(end|start) <=? \\$(count|end); \\$(end|start) \\+= 2\\) \\{',
                ],
            ],
            'LessThan' => [
                'ignoreSourceCodeByRegex' => ['for \\(\\$end = 0; \\$end < \\$count; \\$end \\+= 2\\) \\{'],
            ],
            // Going on once a place is reached only reaches it again.
            'Break_' => ['ignore' => [HunspellSpeller::class.'::isKnownByParts']],
        ],
    ],
];
