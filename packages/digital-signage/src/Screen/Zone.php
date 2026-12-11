<?php

declare(strict_types=1);

namespace Phil\DigitalSignage\Screen;

/**
 * A region of a screen, drawn in the order the screen lists its zones.
 */
enum Zone: string
{
    case Clock = 'clock';
    /** What each room holds now and next. */
    case Programme = 'programme';
    /** The posts under way and the volunteers on duty. */
    case OnDuty = 'on-duty';
    /** The posts that lack volunteers, critical first. */
    case MissingShifts = 'missing-shifts';
    case Announcements = 'announcements';
}
