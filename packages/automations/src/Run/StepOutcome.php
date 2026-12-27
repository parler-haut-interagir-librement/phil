<?php

declare(strict_types=1);

namespace Phil\Automations\Run;

/**
 * How a run left a step: it went on, or it ended there.
 */
enum StepOutcome: string
{
    /** The action was done, the delay began, the filter let the run through, or the branch chose its path. */
    case Passed = 'passed';

    /** The condition of the filter did not hold: the run ended there. */
    case Filtered = 'filtered';

    /** The step failed for good, its retries used: the run ended there. */
    case Failed = 'failed';
}
