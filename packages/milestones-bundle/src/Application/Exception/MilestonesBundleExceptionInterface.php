<?php

declare(strict_types=1);

namespace Phil\MilestonesBundle\Application\Exception;

use Throwable;

/**
 * Every exception the bundle throws of its own; those of `phil/milestones` pass through as they are.
 */
interface MilestonesBundleExceptionInterface extends Throwable
{
}
