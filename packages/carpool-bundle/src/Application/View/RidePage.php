<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Application\View;

/**
 * A page of the rides found.
 */
final readonly class RidePage
{
    /**
     * @param list<RideCard> $rides
     * @param int            $page  the page given, from 1
     */
    public function __construct(
        public array $rides,
        public int $page,
        public int $pages,
        public int $total,
    ) {
    }
}
