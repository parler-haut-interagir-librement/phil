<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Domain\Enum;

/**
 * How the entries of a series open to a member, on top of the date of each entry, which always applies.
 */
enum Unlock: string
{
    /** Each entry opens at its own date, or at once without one. */
    case Open = 'open';

    /** Each entry opens once the member read the one before it. */
    case Sequential = 'sequential';

    /** The entry n opens n - 1 drip intervals after the member started the series. */
    case Drip = 'drip';
}
