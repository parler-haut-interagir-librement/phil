<?php

declare(strict_types=1);

/*
 * What phil/dev-tools reads of this package: its paths and its exceptions to the shared configurations.
 */
return [
    'paths' => ['src', 'tests'],
    // The package is released from its own repository: its CHANGELOG uses every section.
    'docs' => ['public' => true],
    'infection' => [
        'mutators' => [
            // The number of a proof is checked once its whitespace is gone: no final newline is left for `$` without
            // `D` to accept.
            'PregMatchRemoveFlags' => [
                'ignoreSourceCodeByRegex' => [
                    '.*preg_match\\(\'/\\^\\[A-Z0-9-\\]\\{1,64\\}\\$/D\', \\$normalized\\).*',
                ],
            ],
        ],
    ],
];
