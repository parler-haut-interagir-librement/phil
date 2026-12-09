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
    'infection' => [
        'mutators' => [
            // The instants read are columns of the type `datetime_utc_immutable`, which DBAL turns into an instant or
            // null, or refuses itself: the refusal of anything else is never reached.
            'Throw_' => ['ignoreSourceCodeByRegex' => ['.*A stored instant is not one.*']],
            'LogicalOrAllSubExprNegation' => ['ignoreSourceCodeByRegex' => ['.*A stored instant is not one.*']],
        ],
    ],
    'docs' => ['public' => true, 'translations' => 'blocking'],
];
