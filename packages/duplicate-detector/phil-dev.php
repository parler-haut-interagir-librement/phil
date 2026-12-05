<?php

declare(strict_types=1);

use Phil\DuplicateDetector\Similarity\Levenshtein;
use Phil\DuplicateDetector\Similarity\TokenSet;
use Phil\DuplicateDetector\Similarity\Trigram;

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
            // The early 1.0 for the same value saves the computation, which gives exactly 1.0 as well.
            'ReturnRemoval' => ['ignore' => [Levenshtein::class.'::compare', Trigram::class.'::compare', TokenSet::class.'::compare']],
            // The three characters of a trigram in another order are the same permutation for both values: as many
            // trigrams shared, as many in all.
            'Concat' => ['ignoreSourceCodeByRegex' => ['.*\\$trigram = \\$characters\\[\\$index\\]\\.\\$characters\\[\\$index \\+ 1\\]\\.\\$characters\\[\\$index \\+ 2\\];.*']],
            // No Jaro similarity of two texts is exactly 0.7 in floating point (none up to 40 characters, searched):
            // `<` and `<=` part them alike.
            'LessThanOrEqualTo' => ['ignoreSourceCodeByRegex' => ['.*if \\(\\$jaro <= 0\\.7\\) \\{.*']],
        ],
    ],
    'fuzz' => [
        // The similarities, a comparison and a merge plan, on any two values.
        'targets' => ['compare' => 'tests/Fuzz/compare.php'],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    'docs' => [
        'public' => true,
        'translations' => 'blocking',
        // The record-linkage authors and measures the documentation names, and the French name of the normalizers.
        'words' => ['Fellegi', 'Sunter', 'Jaro', 'Jaccard', 'Hélène', 'alikes', 'normaliseur', 'normaliseurs', 'Normaliseur', 'Normaliseurs'],
    ],
];
