<?php

declare(strict_types=1);

namespace Phil\MonitoringBundle\Domain\Contract;

use Phil\MonitoringBundle\Domain\ValueObject\CheckStreak;

/**
 * Where the streak of each check is kept from one round to the next, shared by every worker and server that runs the
 * checks. A check never seen has an empty streak.
 */
interface CheckStreakStore
{
    public function streak(string $check): CheckStreak;

    public function save(string $check, CheckStreak $streak): void;
}
