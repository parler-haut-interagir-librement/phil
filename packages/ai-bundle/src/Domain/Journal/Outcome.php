<?php

declare(strict_types=1);

namespace Phil\AiBundle\Domain\Journal;

/**
 * How the call to the model ended, or that it has not yet.
 */
enum Outcome: string
{
    /** The call runs, or its process died before it ended. */
    case Running = 'running';

    case Succeeded = 'succeeded';
    case Failed = 'failed';
}
