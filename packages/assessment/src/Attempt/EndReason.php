<?php

declare(strict_types=1);

namespace Phil\Assessment\Attempt;

/**
 * Why an attempt ended, kept with it: the results and the statistics tell an attempt sent from one the clock or an
 * adaptive engine stopped.
 */
enum EndReason: string
{
    /** The person sent it. */
    case Submitted = 'submitted';
    /** Its time ran out; the answers recorded before the deadline are marked. */
    case TimeExpired = 'time_expired';
    /** An adaptive engine stopped it, its measure precise enough. */
    case AdaptiveStop = 'adaptive_stop';
}
