<?php

declare(strict_types=1);

namespace Phil\Heatmaps;

/**
 * The device of a page view, in three coarse classes: one map per class, since a page has one layout per class and
 * the fractions of two layouts do not land on the same elements. The application takes it from the `User-Agent` on the
 * server, never from the beacon.
 */
enum DeviceClass: string
{
    case Desktop = 'desktop';
    case Tablet = 'tablet';
    case Mobile = 'mobile';
}
