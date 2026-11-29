<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'docs' => ['public' => true, 'translations' => 'blocking', 'words' => ['leetspeak', 'Scunthorpe', 'scunthorpe']],
    'fuzz' => [
        // The scanner on texts nobody wrote and the codec on stored lists nobody wrote, from the seeds of tests/Fuzz/corpus/<target>.
        'targets' => [
            'scan' => 'tests/Fuzz/scan.php',
        ],
    ],
    'infection' => [
        // Equivalent mutants: each is a shortcut that spares work and cannot change what a scan returns, because the
        // step after it gives the same answer.
        'mutators' => [
            // The text handed to this expression is valid UTF-8 (mb_convert_case and Normalizer return it so) and the
            // class is possessive: the expression has no way to fail, so the cast only satisfies the types.
            'CastString' => ['ignoreSourceCodeByRegex' => ['.*\$folded = \(string\) preg_replace.*']],
            // The candidates of a word are a pure function of its letters: keeping them once per text only saves time.
            'AssignCoalesce' => ['ignoreSourceCodeByRegex' => ['.*\$known\[\$key\] \?\?=.*']],
            // The runs of letters a starred pattern needs are a prefilter: every pattern kept is checked word by word
            // afterwards, so keeping more of them changes nothing.
            'Foreach_' => ['ignoreSourceCodeByRegex' => ['.*foreach \(\$fragments as \$fragment\).*']],
            'Continue_' => ['ignoreSourceCodeByRegex' => ['.*continue 2;.*']],
            'DecrementInteger' => ['ignoreSourceCodeByRegex' => ['.*continue 2;.*']],
            // A full list of hits stops the matcher, and the next hit of the same matcher or of the regexes meets the same
            // check and is dropped: leaving the loop only spares the rest of the work.
            'Break_' => ['ignoreSourceCodeByRegex' => ['.*break;.*']],
            // Without hits, or without allowed words, there is nothing to take out: the filter that follows keeps every
            // hit, and an empty list stays empty.
            'LogicalOr' => ['ignoreSourceCodeByRegex' => ['.*\[\] === \$hits \|\| \[\] === \$this->list->allowed.*']],
            'ReturnRemoval' => ['ignoreSourceCodeByRegex' => ['.*return \$hits;.*']],
        ],
    ],
    'phpstan' => [
        // The fuzz targets run inside nikic/php-fuzzer, which gives them `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
    ],
];
