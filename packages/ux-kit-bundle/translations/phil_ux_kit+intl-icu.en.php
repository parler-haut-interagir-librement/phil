<?php

declare(strict_types=1);

/*
 * The words of the recipes, in the phil_ux_kit domain: the application overrides any of them in its own catalog.
 */
return [
    // Time: a moment and the zone it is written in.
    'time.zone' => '{time} ({zone})',
    // Time with isLocal: the moment written again in the zone of the browser.
    'time.local' => '{time} (your time, {zone})',
    // Pagination: the name of the navigation, then what is read instead of its ellipsis.
    'pagination.label' => 'Pagination',
    'pagination.more' => 'More pages',
    // Pagination: the links to the pages beside; each _label, read by screen readers, holds the words shown.
    'pagination.previous' => 'Previous',
    'pagination.previous_label' => 'Previous page',
    'pagination.next' => 'Next',
    'pagination.next_label' => 'Next page',
];
