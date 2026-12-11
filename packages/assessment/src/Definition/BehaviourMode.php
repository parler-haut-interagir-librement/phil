<?php

declare(strict_types=1);

namespace Phil\Assessment\Definition;

/**
 * When an assessment marks the answers.
 */
enum BehaviourMode: string
{
    /** Every answer is marked once the attempt ends, with its feedback. */
    case Deferred = 'deferred';
    /** Each answer is checked when sent, with its feedback; a wrong one may be tried again, at a penalty. */
    case Interactive = 'interactive';
}
