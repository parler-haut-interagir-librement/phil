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
            // The changes of the content that end before a change of the suggestion are skipped once for every later
            // change, to keep a review linear: looking at them again finds no conflict either, only slower.
            'While_' => ['ignoreSourceCodeByRegex' => ['.*while \\(isset\\(\\$made\\[\\$next\\]\\) && \\$made\\[\\$next\\]\\[1\\] < \\$start\\).*']],
            // A change merged applies, so its offsets are never null: the fallback of the analyser is never read.
            'DecrementInteger' => ['ignoreSourceCodeByRegex' => ['.*\\$change->byteStart \\?\\? 0\\).*', '.*\\$cursor = \\$change->byteEnd \\?\\? 0;.*']],
            'IncrementInteger' => ['ignoreSourceCodeByRegex' => ['.*\\$change->byteStart \\?\\? 0\\).*', '.*\\$cursor = \\$change->byteEnd \\?\\? 0;.*']],
        ],
    ],
    'fuzz' => [
        // The three-way merge of a review, on any three texts.
        'targets' => ['merge' => 'tests/Fuzz/merge.php'],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    'docs' => ['public' => true, 'translations' => 'blocking'],
];
