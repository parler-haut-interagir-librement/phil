<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Domain;

/**
 * Where a pre-order stands. Open until its release comes out; then billed, or lapsed when its deposit was never paid.
 * Withdrawn by the buyer, or cancelled with its release, while still open.
 */
enum PreorderState: string
{
    case Open = 'open';
    case Billed = 'billed';
    case Lapsed = 'lapsed';
    case Withdrawn = 'withdrawn';
    case Cancelled = 'cancelled';
}
