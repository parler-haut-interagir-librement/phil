<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfo;

/**
 * What the information describes: a place people come to, or an event held somewhere.
 */
enum Subject: string
{
    case Venue = 'venue';
    case Event = 'event';
}
