<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'config', 'tests'],
    'deptrac' => [
        // The rules run inside Rector, on the parser it ships.
        'allow' => ['^Rector\\\\.*', '^PhpParser\\\\.*'],
    ],
    'infection' => [
        // Infection reflects the classes it mutates, and only the vendor-bin of Rector has the parent of this one. With a
        // configuration whose `bootstrap` is tests/autoload.php, its mutants all die.
        'excludes' => ['MarkerInterfaceToAttributeRector.php'],
    ],
];
