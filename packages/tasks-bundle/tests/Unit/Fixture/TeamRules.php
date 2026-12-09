<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Tests\Unit\Fixture;

use Override;
use Phil\TasksBundle\Application\Contract\TeamPolicyInterface;

/**
 * A policy of the tests: the members of each team, and those who manage it.
 */
final class TeamRules implements TeamPolicyInterface
{
    /** @var array<string, list<string>> the members, by team */
    public array $members = ['crew' => ['ana', 'bob', 'cat', '42'], 'other' => ['dan']];

    /** @var array<string, list<string>> the managers, by team */
    public array $managers = ['crew' => ['ana'], 'other' => ['dan']];

    /** How many times the policy was asked who sees a team. */
    public int $asked = 0;

    #[Override]
    public function canSee(string $member, string $team): bool
    {
        ++$this->asked;

        return \in_array($member, $this->members[$team] ?? [], true);
    }

    #[Override]
    public function canManage(string $member, string $team): bool
    {
        return \in_array($member, $this->managers[$team] ?? [], true);
    }
}
