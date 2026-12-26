<?php

declare(strict_types=1);

namespace Phil\SpacesBundle\Application;

/**
 * Where a tab goes: one place before, or one place after.
 */
enum TabMove: string
{
    case Up = 'up';

    case Down = 'down';
}
