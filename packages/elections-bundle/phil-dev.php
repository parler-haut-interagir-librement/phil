<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'deptrac' => [
        // The store and its tables read and write through Doctrine DBAL.
        'allow' => ['^Doctrine\\\\DBAL\\\\.*'],
    ],
    'phpstan' => [
        // The fuzz target runs inside nikic/php-fuzzer, which gives it `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
    ],
    'infection' => [
        'mutators' => [
            // DBAL's drivers count the rows an UPDATE changed as an int, so casting the two counts changes nothing; a
            // JSON object read back keys its numeric positions as ints already.
            'CastInt' => ['ignoreSourceCodeByRegex' => ['.*\\(int\\) \\$elections \\+ \\(int\\) \\$candidacies.*', '.*\\$answers\\[\\(int\\) \\$position\\].*']],
            // The instants read are NOT NULL columns, which the type of DBAL turns into an instant or refuses itself.
            'Throw_' => ['ignoreSourceCodeByRegex' => ['.*A stored instant is not one.*']],
        ],
    ],
    'fuzz' => [
        // The values a manager or a candidate types, read strictly: kept within their bounds, or refused with
        // InvalidElection alone.
        'targets' => ['election-values' => 'tests/Fuzz/election-values.php'],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    'docs' => ['public' => true, 'translations' => 'blocking'],
];
