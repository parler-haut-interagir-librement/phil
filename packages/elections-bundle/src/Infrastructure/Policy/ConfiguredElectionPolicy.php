<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Infrastructure\Policy;

use Override;
use Phil\ElectionsBundle\Application\Contract\ElectionPolicyInterface;
use Phil\ElectionsBundle\Domain\Model\Election;

/**
 * The policy of an application that names none: the configured managers manage the elections of every scope, and
 * those of a scope the elections of that scope; the configured scrutineers scrutinize every election, or, when none is
 * configured, the managers of its scope do; every member stands and votes. An application with thresholds — a
 * reputation, a seniority — names its own policy.
 */
final readonly class ConfiguredElectionPolicy implements ElectionPolicyInterface
{
    /**
     * @param list<string>                $managers      the members who manage every scope
     * @param array<string, list<string>> $scopeManagers the members who manage a scope, by scope
     * @param list<string>                $scrutineers   the members who scrutinize every election
     */
    public function __construct(
        private array $managers = [],
        private array $scopeManagers = [],
        private array $scrutineers = [],
    ) {
    }

    #[Override]
    public function mayManage(string $member, string $scope): bool
    {
        return \in_array($member, $this->managers, true) || \in_array($member, $this->scopeManagers[$scope] ?? [], true);
    }

    #[Override]
    public function mayStand(string $member, Election $election): bool
    {
        return true;
    }

    #[Override]
    public function mayVote(string $member, Election $election): bool
    {
        return true;
    }

    #[Override]
    public function mayScrutinize(string $member, Election $election): bool
    {
        return [] === $this->scrutineers ? $this->mayManage($member, $election->scope()) : \in_array($member, $this->scrutineers, true);
    }
}
