<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Domain\Enum;

/**
 * Where a series stands: still publishing, paused for a while, or finished.
 */
enum SeriesStatus: string
{
    case Ongoing = 'ongoing';
    case Paused = 'paused';
    case Finished = 'finished';
}
