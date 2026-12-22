<?php

declare(strict_types=1);

namespace Phil\Bench;

/**
 * What the comparison of a series with its baseline says of its times.
 */
enum Verdict: string
{
    case Slower = 'slower';
    case Faster = 'faster';
    case Same = 'same';

    /** Too few iterations for the test to tell a change from the noise, however large it is. */
    case TooFew = 'too few iterations';
}
