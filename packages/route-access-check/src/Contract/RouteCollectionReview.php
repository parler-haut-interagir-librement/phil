<?php

declare(strict_types=1);

namespace Phil\RouteAccessCheck\Contract;

use Symfony\Component\Routing\RouteCollection;

/**
 * A review of the application as a whole, given the routes it loads: the checker reports what it finds among the
 * configuration warnings, after those of the detectors.
 */
interface RouteCollectionReview
{
    /**
     * @return list<string> one sentence per weakness
     */
    public function configurationWarnings(RouteCollection $routes): array;
}
