<?php

declare(strict_types=1);

namespace Phil\QrMenu;

/**
 * Whether an item, or one of its variants, can be ordered now. A sold-out item stays on the menu, greyed and named
 * so, for the guest who came for it; a hidden one leaves the menu the guests read until it comes back.
 */
enum Availability: string
{
    case Available = 'available';
    case SoldOut = 'sold-out';
    case Hidden = 'hidden';
}
