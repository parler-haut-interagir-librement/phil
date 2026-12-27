<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'docs' => ['public' => true, 'translations' => 'blocking'],
    'fuzz' => [
        // The formula parser and evaluator on sources nobody wrote, and the codec on stored definitions nobody wrote,
        // from the seeds of tests/Fuzz/corpus/<target>.
        'targets' => [
            'formula' => 'tests/Fuzz/formula.php',
            'codec' => 'tests/Fuzz/codec.php',
        ],
    ],
    'infection' => [
        // Equivalent mutants: each changes what the code does, never what it returns.
        'mutators' => [
            // A key set to false is as present as one set to true, for isset() and for array_keys(): only the keys are read.
            'TrueValue' => ['ignoreSourceCodeByRegex' => ['.*\$seen\[\$choice\] = true;.*', '.*\$this->fields\[\$name\] = true;.*', '.*\$path\[\$next\] = true;.*']],
            // The constructor sets the fields and the relations by their keys, one by one: whether the lists it is given
            // are lists or arrays with keys, it reads the same.
            'UnwrapArrayValues' => ['ignoreSourceCodeByRegex' => ['.*return new self\(.*array_values.*']],
            // Only a count has no field, and a count returns before the rows are read: the cast only satisfies the type.
            'CastString' => ['ignoreSourceCodeByRegex' => ['.*\$row\[\(string\) \$node->field\].*']],
            // The formula order holds the keys of formula fields only: a formula is never missing there, the nullsafe call
            // only satisfies the type.
            'NullSafeMethodCall' => ['ignoreSourceCodeByRegex' => ['.*\$field->formula\?->evaluate.*']],
        ],
    ],
    'phpstan' => [
        // The fuzz targets run inside nikic/php-fuzzer, which gives them `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
    ],
];
