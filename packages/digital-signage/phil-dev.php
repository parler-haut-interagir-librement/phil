<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'phpstan' => [
        // The fuzz target runs inside nikic/php-fuzzer, which gives it `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
    ],
    'fuzz' => [
        // A schedule from another system, in either form: read, or refused with InvalidProgramme alone.
        'targets' => ['digital-signage-frab' => 'tests/Fuzz/frab-reader.php'],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    'deptrac' => [
        // The screens are plain PHP; the precache list of phil/pwa-bundle and the rosters of phil/shifts, a suggested
        // package, are each seen by one adapter only.
        'layers' => [
            'PhilDigitalSignage' => '^Phil\\\\DigitalSignage\\\\(?!Pwa\\\\|Shifts\\\\).*',
            'PhilDigitalSignagePwa' => '^Phil\\\\DigitalSignage\\\\Pwa\\\\.*',
            'PhilDigitalSignageShifts' => '^Phil\\\\DigitalSignage\\\\Shifts\\\\.*',
        ],
        'ruleset' => [
            'PhilDigitalSignage' => ['DefaultAllowed'],
            'PhilDigitalSignagePwa' => ['PhilDigitalSignage', 'PhilPwaBundleApplication', 'DefaultAllowed'],
            'PhilDigitalSignageShifts' => ['PhilDigitalSignage', 'PhilShifts', 'DefaultAllowed'],
        ],
    ],
    'js' => ['paths' => ['assets', 'tests/js']],
    'docs' => [
        'public' => true,
        'translations' => 'blocking',
        'words' => ['frab', 'C3VOC', 'kiosk', 'précache'],
    ],
];
