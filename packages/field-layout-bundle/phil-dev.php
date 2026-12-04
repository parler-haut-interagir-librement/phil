<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'deptrac' => [
        // The Console is suggested: the command in Infrastructure/Console is wired by the bundle class only when it is
        // installed.
        'integrations' => ['Infrastructure/Console'],
    ],
    'phpstan' => [
        // The fuzz targets run inside nikic/php-fuzzer, which gives them `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
    ],
    'fuzz' => [
        // The reader of layout files on any text, as YAML and as JSON.
        'targets' => [
            'layout-file' => 'tests/Fuzz/layout-file.php',
        ],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    'infection' => [
        'mutators' => [
            // An array key that is a digit string is an integer key whichever way it is written: the operator of a rule and
            // the name of a field are only used as keys and matched, and a field name only reaches a message.
            'CastString' => [
                'ignoreSourceCodeByRegex' => [
                    '.*\\$operator = \\(string\\) array_key_first\\(\\$rule\\);.*',
                    '.*\\$normalized\\[\\(string\\) \\$field\\] = .*',
                ],
            ],
            // The fields that are placed are only looked up by key, in array_diff_key(): their value is never read.
            'TrueValue' => ['ignoreSourceCodeByRegex' => ['.*\\$placed\\[\\$placement->field\\] = true;.*']],
            // array_splice() renumbers the integer keys of what it keeps, and a length of -1 from the offset -1 removes
            // nothing, as a length of 0 does.
            'UnwrapArrayValues' => ['ignoreSourceCodeByRegex' => ['.*\\$prefixes = array_values\\(\\$this->array\\(.*']],
            'DecrementInteger' => ['ignoreSourceCodeByRegex' => ['.*array_splice\\(\\$prefixes, -1, 0, .*']],
        ],
    ],
    'js' => ['paths' => ['assets', 'tests/js']],
    'docs' => ['public' => true, 'translations' => 'blocking', 'words' => ['autoconfiguré', 'editability', 'éditabilité', 'fieldsets']],
];
