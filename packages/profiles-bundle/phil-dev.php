<?php

declare(strict_types=1);

use Phil\ProfilesBundle\Infrastructure\Html\RelMe;
use Phil\ProfilesBundle\Infrastructure\Http\HttpLinkChecker;

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'phpstan' => [
        // The fuzz targets run inside nikic/php-fuzzer, which gives them `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
    ],
    'infection' => [
        // The test of the pruning saves thousands of rows: its time alone nears Infection's 10 seconds, past which it skips
        // the mutants of the store.
        'timeout' => 60,
        'mutators' => [
            // The offset of the check only has to be 0 or more: 0 and 1 pass it alike, and nothing else reads it.
            'IncrementInteger' => ['ignoreSourceCodeByRegex' => ['.*Identifier::page\\(\\$limit, 0\\);.*']],
            // The links are only added below the bound: a loop that goes on past it adds none, and only reads the rest slower.
            'Break_' => ['ignore' => [RelMe::class.'::links']],
            // A response served from another origin, or of another type, is cancelled, then returned as unread: were it
            // not returned, the stream of a cancelled response throws, and the catch below returns the same null.
            'ReturnRemoval' => ['ignore' => [HttpLinkChecker::class.'::read::76', HttpLinkChecker::class.'::read::84']],
        ],
    ],
    'fuzz' => [
        // The reader of the rel="me" links, on any HTML a linked page could answer.
        'targets' => [
            'rel-me' => 'tests/Fuzz/rel-me.php',
        ],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    'docs' => ['public' => true, 'translations' => 'blocking'],
];
