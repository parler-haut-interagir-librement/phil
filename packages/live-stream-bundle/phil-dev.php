<?php

declare(strict_types=1);

use Phil\LiveStreamBundle\Domain\Service\SimilarQuestions;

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
            // mb_strtolower() writes valid UTF-8, which Normalizer never refuses: the cast only types its false.
            'CastString' => [
                'ignore' => [SimilarQuestions::class.'::sortedWords'],
            ],
            // The first column of the table is 0 and every count is at least 0: max() picks the same against -1.
            'DecrementInteger' => [
                'ignoreSourceCodeByRegex' => ['\\$current = \\[0\\];'],
            ],
        ],
    ],
    'fuzz' => [
        // Any bytes as a recording's playlist: refused, or read into a timeline that holds together.
        'targets' => [
            'live-stream-playlist' => 'tests/Fuzz/media-playlist.php',
        ],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    'js' => ['paths' => ['assets', 'tests/js']],
    'docs' => [
        'public' => true,
        'translations' => 'blocking',
        // The French questions of the stage are quoted as written in the English documentation.
        'words' => ['Owncast', "d'Owncast", 'multivariant', 'multivariante', 'fuzzé', 'Peut', 'peut', 'enregistrer', "l'enregistrer", 'présente'],
    ],
];
