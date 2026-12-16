<?php

declare(strict_types=1);

namespace Phil\ShareLinks;

/**
 * The openings of a link: every one, and the distinct visitors of each day added up. A visitor who comes back on
 * another day counts again, because the salt that would tell them apart is gone.
 */
final readonly class VisitCount
{
    public function __construct(public int $total, public int $unique)
    {
    }
}
