<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'js' => ['paths' => ['assets', 'tests/js', 'tests/Browser/App/assets']],
    'docs' => [
        'translations' => 'blocking',
        'words' => ['shoppable', 'Shoppable', 'popover', 'popovers', 'popovertarget', 'SKU', 'SKUs', 'WCAG', 'Échap'],
    ],
];
