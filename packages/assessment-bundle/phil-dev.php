<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests', 'config'],
    'deptrac' => [
        // The repositories and the tables read and write through Doctrine DBAL.
        'allow' => ['^Doctrine\\\\DBAL\\\\.*'],
    ],
    'infection' => [
        'mutators' => [
            // A file sent is read one byte past the bound of a file of questions so that a larger one is told apart;
            // reading two bytes past it refuses the same files, with one byte more in memory.
            'IncrementInteger' => ['ignoreSourceCodeByRegex' => ['.*QuestionImportProfile::MAX_BYTES \\+ 1.*']],
            // An offset below zero is read as zero: a default of -1 lists the same questions as a default of 0.
            'DecrementInteger' => ['ignoreSourceCodeByRegex' => ['.*public function latestOfEach\\(int \\$limit = 200, int \\$offset = 0\\): array']],
            // A text column binds its value as a string, as a column without a type does: the entry only names the type.
            'ArrayItemRemoval' => ['ignoreSourceCodeByRegex' => ['.*\\$types = \\[\'definition\' => Types::TEXT, \'updated_at\' => Types::DATETIME_UTC_IMMUTABLE\\];']],
        ],
    ],
    'js' => ['paths' => ['assets', 'tests/js']],
    'twig' => ['paths' => ['templates']],
    'docs' => ['public' => true, 'translations' => 'blocking'],
];
