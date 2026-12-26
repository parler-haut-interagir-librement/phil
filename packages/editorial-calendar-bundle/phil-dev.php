<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    // Written, not tested yet: the gates leave it out when asked to (--skip-planned, PHIL_DEV_SKIP_PLANNED=1).
    'status' => 'planned',
    'paths' => ['src'],
    'deptrac' => [
        // The directories that use a package the application may not have.
        'integrations' => ['Infrastructure/Privacy', 'Infrastructure/ScheduledTransitions'],
    ],
    'docs' => ['translations' => 'blocking'],
];
