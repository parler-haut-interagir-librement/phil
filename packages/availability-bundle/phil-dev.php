<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests', 'config'],
    'twig' => ['paths' => ['templates']],
    'deptrac' => [
        'integrations' => true,
    ],
    'phpstan' => [
        'ignoreErrors' => [
            [
                // The type phil/ddd-bundle registers for each identifier: PHPStan reads the column as a string.
                'identifier' => 'doctrine.columnType',
                'paths' => ['src/Domain/Model/StoredAbsence.php', 'src/Domain/Model/StoredDate.php'],
            ],
        ],
    ],
    'infection' => [
        'mutators' => [
            // A boolean adds the same number, cast or not.
            'CastInt' => ['ignoreSourceCodeByRegex' => ['\\$failed \\+= \\(int\\) .*']],
            // The unit tests read no schema: the functional tests write every column, on each database.
            'FalseValue' => ['ignoreSourceCodeByRegex' => ['.\\[ORM.*']],
            'IncrementInteger' => ['ignoreSourceCodeByRegex' => ['.\\[ORM.*']],
            'DecrementInteger' => ['ignoreSourceCodeByRegex' => ['.\\[ORM.*']],
            // For a new absence there is no reason to hide: the default is never read.
            'TrueValue' => ['ignoreSourceCodeByRegex' => ['.\\[ORM.*', '.*bool \\$seesReason = true.*']],
            // The seconds are tried on both sides, added or taken away.
            'Plus' => ['ignoreSourceCodeByRegex' => ['.*\\$local->getTimestamp\\(\\) \\+ \\$seconds.*']],
        ],
    ],
    'docs' => ['translations' => 'blocking'],
];
