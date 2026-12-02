<?php

declare(strict_types=1);

use Phil\GlossaryBundle\Application\Matching\TermMatcher;
use Rector\Doctrine\CodeQuality\Rector\Property\ColumnTypeToTypesConstantRector;

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'twig' => ['paths' => ['templates']],
    'docs' => ['public' => true, 'translations' => 'blocking'],
    'phpstan' => [
        // The fuzz targets run inside nikic/php-fuzzer, which gives them `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
    ],
    'rector' => [
        // Nothing of Doctrine but its mapping attributes enters the domain (Deptrac, PHPArkitect): the column types of
        // the entity stay strings rather than constants of Doctrine DBAL.
        'skip' => [
            ColumnTypeToTypesConstantRector::class => ['src/Domain/Model/Term.php'],
        ],
    ],
    'infection' => [
        'mutators' => [
            // The guard of find() only spares the expressions the work: with no spelling, no text or a text that is not UTF-8,
            // they find nothing as well (a `u` expression fails on invalid UTF-8, and `find()` has no word to look at).
            'LogicalOr' => ['ignoreSourceCodeByRegex' => ['.*\\[\\] === \\$this->owners \\|\\| \'\' === \\$text.*']],
            'ReturnRemoval' => ['ignore' => [TermMatcher::class.'::find']],
            // The first-word pass only saves regular expressions: the words inside a spelling found, and the shorter spellings
            // at the same word, are tried or not, and find() drops what overlaps a hit found before in either case.
            'DecrementInteger' => ['ignoreSourceCodeByRegex' => ['.*\\$free = 0;.*']],
            'Plus' => ['ignoreSourceCodeByRegex' => ['.*\\$free = \\$offset \\+ \\\\strlen\\(\\$match\\[0\\]\\);.*']],
            'Break_' => ['ignore' => [TermMatcher::class.'::byWords']],
            // Were every spelling kept among those that start with neither a letter nor a digit, the same ones would be found
            // by the expressions over the whole text, only slower.
            'PregMatchMatches' => ['ignoreSourceCodeByRegex' => ['.*preg_match\\(\'~\\^\\[\\\\p\\{L\\}.*']],
            // Two kinds of key stay apart under any two distinct prefixes.
            'Ternary' => ['ignoreSourceCodeByRegex' => ['.*\\(\\$spelling\\[1\\] \\? \'s\' : \'i\'\\).*']],
            // Sets that are only read with isset(), which holds for a false value as for a true one, and keys that are listed.
            'TrueValue' => ['ignoreSourceCodeByRegex' => [
                '.*\\$slugs\\[\\$(?:slug|otherSlug)\\] = true;.*',
                '.*\\$done\\[\\$slug\\] = true;.*',
                '.*\\$linked = \\[\\$label->key\\(\\$caseSensitive\\) => true\\];.*',
                '.*\\$linked\\[\\$form->key\\(\\$caseSensitive\\)\\] = true;.*',
                '.*\\$exact = \\[\\$label->text => true\\];.*',
                '.*\\$exact\\[\\$form->text\\] = true;.*',
            ]],
            // Normalizer::normalize() fails on no valid UTF-8 text, which was checked at the top.
            'CastString' => ['ignoreSourceCodeByRegex' => ['.*\\(string\\) Normalizer::normalize.*']],
        ],
    ],
    'fuzz' => [
        // The reading, the linking and the spelling check on HTML nobody wrote, from the seeds of tests/Fuzz/corpus/<target>.
        'targets' => [
            'html-linking' => 'tests/Fuzz/html-linking.php',
        ],
    ],
];
