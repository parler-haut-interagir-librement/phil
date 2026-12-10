<?php

declare(strict_types=1);

namespace Phil\SearchConsole;

/**
 * Which days a report counts: the final ones only, or the latest ones too, whose figures may still change. The rows of
 * those days come back marked provisional.
 */
enum DataState: string
{
    /** The days whose figures are final: two or three days behind. */
    case Final = 'final';

    /** The final days and the latest ones, provisional. */
    case All = 'all';

    /** As `All`, by the hour: the state the `hour` dimension needs. */
    case HourlyAll = 'hourly_all';
}
