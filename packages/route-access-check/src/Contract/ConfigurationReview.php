<?php

declare(strict_types=1);

namespace Phil\RouteAccessCheck\Contract;

/**
 * A detector that also judges the configuration it reads as a whole, beyond any one route: the checker reports what it
 * finds among the warnings.
 */
interface ConfigurationReview
{
    /**
     * @return list<string> one sentence per weakness of the configuration
     */
    public function configurationWarnings(): array;
}
