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
];
