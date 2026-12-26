<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'deptrac' => [
        // The directories that use a package the bundle only suggests: the schema of the ORM, the privacy requests, the
        // contribution policy on phil/trust-levels, and Twig for the pages.
        'integrations' => ['Infrastructure/Doctrine', 'Infrastructure/Http', 'Infrastructure/Policy', 'Infrastructure/Privacy', 'Infrastructure/Twig'],
    ],
    'twig' => ['paths' => ['templates']],
    'docs' => ['public' => true, 'translations' => 'blocking'],
];
