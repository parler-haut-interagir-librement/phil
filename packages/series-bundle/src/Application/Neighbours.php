<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Application;

use Phil\SeriesBundle\Domain\Model\Entry;

/**
 * An entry with the one before it and the one after it in its series, for the links "previous" and "next"; null at
 * either end.
 */
final readonly class Neighbours
{
    public function __construct(
        public ?Entry $previous,
        public Entry $current,
        public ?Entry $next,
        public int $total,
    ) {
    }
}
