<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\ElectionsBundle\Domain\Model\Election;
use Phil\ElectionsBundle\Infrastructure\Policy\ConfiguredElectionPolicy;
use Phil\ElectionsBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ConfiguredElectionPolicy::class)]
final class ConfiguredElectionPolicyTest extends TestCase
{
    public function testTheManagersOfEveryScopeAndOfOne(): void
    {
        $policy = new ConfiguredElectionPolicy(['boss'], ['forum' => ['mod']]);

        self::assertTrue($policy->mayManage('boss', 'forum'));
        self::assertTrue($policy->mayManage('boss', 'help'));
        self::assertTrue($policy->mayManage('mod', 'forum'));
        self::assertFalse($policy->mayManage('mod', 'help'));
        self::assertFalse($policy->mayManage('ann', 'forum'));
        self::assertFalse(new ConfiguredElectionPolicy()->mayManage('boss', 'forum'));
    }

    public function testEveryMemberStandsAndVotes(): void
    {
        $policy = new ConfiguredElectionPolicy();

        self::assertTrue($policy->mayStand('ann', $this->election('forum')));
        self::assertTrue($policy->mayVote('ann', $this->election('forum')));
    }

    public function testTheScrutineersOrTheManagersOfTheScope(): void
    {
        $configured = new ConfiguredElectionPolicy(['boss'], ['forum' => ['mod']], ['judge']);

        self::assertTrue($configured->mayScrutinize('judge', $this->election('forum')));
        self::assertFalse($configured->mayScrutinize('boss', $this->election('forum')));
        self::assertFalse($configured->mayScrutinize('mod', $this->election('forum')));

        $managers = new ConfiguredElectionPolicy(['boss'], ['forum' => ['mod']]);

        self::assertTrue($managers->mayScrutinize('boss', $this->election('help')));
        self::assertTrue($managers->mayScrutinize('mod', $this->election('forum')));
        self::assertFalse($managers->mayScrutinize('mod', $this->election('help')));
        self::assertFalse($managers->mayScrutinize('judge', $this->election('forum')));
    }

    private function election(string $scope): Election
    {
        return new Election('01JDRZ0000000000000000000A', $scope, 'Moderators', null, 1, World::schedule(), [], true, 'boss', new DateTimeImmutable('2026-12-04 10:00:00 UTC'));
    }
}
