<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Application;

use Phil\ClassifiedsBundle\Domain\Model\Ad;

/**
 * One page of a search.
 */
final readonly class AdPage
{
    /**
     * @param list<Ad> $ads
     * @param bool     $more    whether another page follows
     * @param bool     $partial whether the search stopped before the oldest ads, too many to read: the page says so, and
     *                          asks to narrow it
     */
    public function __construct(
        public array $ads,
        public bool $more,
        public bool $partial,
    ) {
    }
}
