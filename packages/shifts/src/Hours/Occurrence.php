<?php

declare(strict_types=1);

namespace Phil\Shifts\Hours;

/**
 * Which of the two instants a local time names when the clocks fall back and an hour repeats: 1:45 in Toronto on
 * 2026-11-01 is 1:45 −04:00, then 1:45 −05:00 an hour later. A time that does not repeat names one instant either way.
 */
enum Occurrence: string
{
    case Earlier = 'earlier';
    case Later = 'later';
}
