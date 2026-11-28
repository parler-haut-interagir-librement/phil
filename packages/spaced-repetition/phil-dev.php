<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'docs' => ['public' => true, 'translations' => 'blocking', 'words' => ['FSRS', 'replanifie', 'rétrievabilité']],
    'fuzz' => [
        // The codec on stored cards and review logs nobody wrote, from the seeds of tests/Fuzz/corpus/<target>.
        'targets' => [
            'codec' => 'tests/Fuzz/codec.php',
        ],
    ],
    'infection' => [
        'mutators' => [
            'DecrementInteger' => ['ignoreSourceCodeByRegex' => [
                // A card never holds a negative step: `Card` refuses one, and the lower bound of the step is only there for the analyser, so a lower bound of −1 or a start at −1 changes nothing.
                '.*\\$step = max\\(0, \\$step\\);.*',
                '.*CardState::New => \\$this->stepped\\(\\$this->parameters->learningSteps, 0, .*',
                // A learning or relearning card always holds a step (`Card` refuses one without), so the default of `?? 0` is never read.
                '.*\\$card->step \\?\\? 0.*',
            ]],
            'IncrementInteger' => ['ignoreSourceCodeByRegex' => [
                '.*\\$card->step \\?\\? 0.*',
                // No integer day count rounds differently when the ramp starts at 1 instead of 0: its first day of effect is the eighth, where it is 1.
                '.*\\$ramp = max\\(0, min\\(\\$days, 20\\) - 7\\);.*',
            ]],
            // The interval before the spread is a whole number: `$high` only feeds a later cast and a floored product.
            'CastInt' => ['ignoreSourceCodeByRegex' => ['.*\\$high = \\(int\\) min\\(\\$maximum, round\\(\\$days \\+ \\$delta\\)\\);.*']],
            // A card holds a stability and a difficulty together or neither (`Card` refuses one without the other), so `||` and `&&` agree.
            'LogicalOr' => ['ignoreSourceCodeByRegex' => [
                '.*return null === \\$this->stability \\|\\| null === \\$this->difficulty.*',
                '.*if \\(!\\$card->lastReview instanceof DateTimeImmutable \\|\\| null === \\$card->stability\\).*',
            ]],
            // A review card always has a stability and a last review, so its retrievability is never null; the cast tells the analyser.
            'CastFloat' => ['ignoreSourceCodeByRegex' => ['.*\\$recall\\[\\] = \\(float\\) \\$this->scheduler->retrievability.*']],
        ],
    ],
    'phpstan' => [
        // The fuzz targets run inside nikic/php-fuzzer, which gives them `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
    ],
];
