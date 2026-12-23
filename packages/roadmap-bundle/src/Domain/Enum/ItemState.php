<?php

declare(strict_types=1);

namespace Phil\RoadmapBundle\Domain\Enum;

/**
 * Where an item stands: open in a column of the roadmap, shipped in a release, or dropped with its reason.
 */
enum ItemState: string
{
    case Open = 'open';
    case Shipped = 'shipped';
    case Dropped = 'dropped';
}
