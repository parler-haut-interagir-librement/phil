<?php

declare(strict_types=1);

use Phil\ContentTransferBundle\Infrastructure\Doctrine\DbalIdentityMap;

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests', 'config'],
    'deptrac' => [
        // The identity map, the receipts and their schema read and write through Doctrine DBAL.
        'allow' => ['^Doctrine\\\\DBAL\\\\.*'],
    ],
    'docs' => ['public' => true, 'translations' => 'blocking'],
    'infection' => [
        'mutators' => [
            // One byte past the bound only tells a package too large from one just large enough: two do as well.
            'IncrementInteger' => ['ignoreSourceCodeByRegex' => ['.*PackageJson::MAX_BYTES \\+ 1.*']],
            // Another media type is refused before its body is used: reading it anyway only costs bytes.
            'ArrayItemRemoval' => ['ignoreSourceCodeByRegex' => ['.*new ReadRule\\(self::JSON, \\[self::JSON\\]\\).*']],
            // Without the return, the insert of a row that exists fails and the same update runs again.
            'ReturnRemoval' => ['ignore' => [DbalIdentityMap::class.'::remember']],
        ],
    ],
];
