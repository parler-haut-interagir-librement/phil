<?php

declare(strict_types=1);

namespace Phil\MilestonesBundle\Tests\Unit\Fixture;

use Phil\MilestonesBundle\Application\ConfiguredGoalCatalog;

/**
 * The goals the tests share: `pledges` counts an amount, with a milestone by the administration and a hidden one;
 * `days` counts the days from 2026-12-01 in Montréal.
 */
final class Goals
{
    private function __construct()
    {
    }

    public static function catalog(): ConfiguredGoalCatalog
    {
        return new ConfiguredGoalCatalog([
            'pledges' => [
                'counter' => 'amount',
                'start' => null,
                'timezone' => 'UTC',
                'milestones' => [
                    self::milestone('hundred', 100, label: 'A hundred'),
                    self::milestone('secret', 150, visibility: 'hidden', rewardTerm: 'until_close'),
                    self::milestone('approved', 200, unlock: 'by_administration'),
                    self::milestone('thousand', 1_000),
                ],
            ],
            'days' => [
                'counter' => 'day',
                'start' => '2026-12-01 00:00',
                'timezone' => 'America/Toronto',
                'milestones' => [self::milestone('day-two', 2), self::milestone('day-five', 5)],
            ],
        ]);
    }

    /**
     * @return array{id: string, threshold: int, unlock: string, visibility: string, reward_term: string, label: ?string}
     */
    public static function milestone(string $id, int $threshold, string $unlock = 'automatic', string $visibility = 'published', string $rewardTerm = 'kept', ?string $label = null): array
    {
        return ['id' => $id, 'threshold' => $threshold, 'unlock' => $unlock, 'visibility' => $visibility, 'reward_term' => $rewardTerm, 'label' => $label];
    }
}
