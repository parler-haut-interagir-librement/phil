<?php

declare(strict_types=1);

namespace Phil\StoryGraph\Check;

/**
 * How much a finding matters.
 */
enum Severity: string
{
    /** A reader is stuck, or a condition reads what the story does not hold: fix before publishing. */
    case Error = 'error';

    /** A reader may be stuck, or part of the story is never read: look before publishing. */
    case Warning = 'warning';

    /** Allowed and often meant, such as a loop back to a hub: shown so that the author knows. */
    case Notice = 'notice';
}
