<?php

declare(strict_types=1);

namespace Phil\RoadmapBundle\Domain\Enum;

/**
 * The column of an open item: what is being done now, what comes next, what comes later. A roadmap promises an order,
 * never a date.
 */
enum Horizon: string
{
    case Now = 'now';
    case Next = 'next';
    case Later = 'later';
}
