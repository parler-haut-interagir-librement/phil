<?php

declare(strict_types=1);

use Phil\Spaces\ModuleRegistry;

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'phpstan' => [
        // The fuzz targets run inside nikic/php-fuzzer, which gives them `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
    ],
    'infection' => [
        'mutators' => [
            // The names are only kept as keys, then read with isset() and array_keys(): a false value holds for a true one.
            'TrueValue' => [
                'ignoreSourceCodeByRegex' => [
                    '.*\\$unique\\[Identifier::definitionName\\(\\$name, \\$what\\)\\] = true;.*',
                    '.*\\$done\\[\\$name\\] = true;.*',
                    '.*\\$successors\\[.*\\]\\[.*\\] = true;.*',
                    '.*\\$roles\\[Identifier::definitionName\\(\\$role, .role.\\)\\] = true;.*',
                    '.*\\$active\\[\\$name\\] = true;.*',
                    '.*\\$seen\\[\\$name\\] = true;.*',
                    '.*\\$unique\\[Identifier::name\\(\\$role, .role.\\)\\] = true;.*',
                    '.*\\$names\\[Identifier::definitionName\\(\\$module, .module.\\)\\] = true;.*',
                ],
            ],
            // A module already visited is skipped only to save the walk: visiting it again finds the same order, and no
            // cycle, since a module is marked done only once its dependencies hold none.
            'ReturnRemoval' => ['ignore' => [ModuleRegistry::class.'::visit']],
        ],
    ],
    'fuzz' => [
        'targets' => [
            // The state reader, on any bytes a database column could hold.
            'space-state' => 'tests/Fuzz/space-state.php',
            // The module reader, on any JSON a configuration file could give.
            'module-definition' => 'tests/Fuzz/module-definition.php',
        ],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    'docs' => ['public' => true, 'translations' => 'blocking'],
];
