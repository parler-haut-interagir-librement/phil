<?php

declare(strict_types=1);

namespace Phil\DigitalSignage\Announcement;

enum Priority: string
{
    case Normal = 'normal';
    /** Takes over every screen it targets, whatever its zones: an evacuation, a room change. */
    case Urgent = 'urgent';
}
