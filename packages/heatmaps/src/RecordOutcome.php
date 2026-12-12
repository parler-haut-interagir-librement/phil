<?php

declare(strict_types=1);

namespace Phil\Heatmaps;

/**
 * What became of a contribution. Only {@see self::Recorded} counted anything.
 */
enum RecordOutcome: string
{
    case Recorded = 'recorded';
    case OptedOut = 'opted-out';
    case UndeclaredRoute = 'undeclared-route';
    case NothingToRecord = 'nothing-to-record';
}
