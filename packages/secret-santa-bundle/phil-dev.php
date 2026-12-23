<?php

declare(strict_types=1);

use Phil\SecretSantaBundle\Infrastructure\Doctrine\DbalExchanges;

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'deptrac' => [
        // The directories that use a package the bundle only suggests: the schema of the ORM, the privacy requests.
        'integrations' => ['Infrastructure/Doctrine', 'Infrastructure/Privacy'],
    ],
    'infection' => [
        'mutators' => [
            // DBAL makes the columns of a primary key NOT NULL whatever their own flag says.
            'TrueValue' => ['ignoreSourceCodeByRegex' => ['.*self::column\\(\'id\', Types::STRING, true.*']],
            // SQLite sorts the rows of a UNION to drop the doubles; SQL alone promises no order.
            'FunctionCallRemoval' => ['ignore' => [DbalExchanges::class.'::involving']],
        ],
    ],
    'docs' => ['public' => true, 'translations' => 'blocking'],
];
