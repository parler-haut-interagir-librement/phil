<?php

declare(strict_types=1);

namespace Phil\FieldLayout;

/**
 * The width of a placement, in quarters of its row.
 */
enum Width: int
{
    case Quarter = 1;
    case Half = 2;
    case ThreeQuarters = 3;
    case Full = 4;
}
