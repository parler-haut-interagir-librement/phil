<?php

declare(strict_types=1);

namespace Phil\MilestonesBundle\Application\Contract;

use Phil\MilestonesBundle\Application\GoalDefinition;

/**
 * The goals the application defines. The bundle's default reads them from its configuration; alias this interface to
 * a service of your own to read them from elsewhere.
 */
interface GoalCatalogInterface
{
    /**
     * The goal of that identifier, or null when the application defines none.
     */
    public function get(string $goalId): ?GoalDefinition;

    /**
     * Every goal, each once.
     *
     * @return iterable<GoalDefinition>
     */
    public function all(): iterable;
}
