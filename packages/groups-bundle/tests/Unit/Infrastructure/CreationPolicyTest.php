<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Tests\Unit\Infrastructure;

use Phil\GroupsBundle\Infrastructure\Policy\OpenCreationPolicy;
use Phil\GroupsBundle\Infrastructure\Policy\TrustLevelCreationPolicy;
use Phil\TrustLevels\InMemoryTrustStore;
use Phil\TrustLevels\Level;
use Phil\TrustLevels\TrustLadder;
use Phil\TrustLevels\TrustLevels;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(OpenCreationPolicy::class)]
#[CoversClass(TrustLevelCreationPolicy::class)]
final class CreationPolicyTest extends TestCase
{
    private function trustLevels(): TrustLevels
    {
        $levels = new TrustLevels(TrustLadder::default(), new InMemoryTrustStore(), new MockClock('2026-12-02 10:00:00'));
        $levels->grant('ana', 'member', 'staff', 'Known.');

        return $levels;
    }

    public function testEveryoneCreatesUnderTheOpenPolicy(): void
    {
        self::assertNull(new OpenCreationPolicy()->refusal('anyone'));
    }

    public function testTheTrustLevelOpensTheCreation(): void
    {
        $policy = new TrustLevelCreationPolicy($this->trustLevels());

        self::assertNull($policy->refusal('ana'));
        self::assertSame('Creating a group opens at the trust level "member".', (string) $policy->refusal('bo'));
    }

    public function testAnotherPrivilegeMayOpenIt(): void
    {
        $levels = new TrustLevels(new TrustLadder([new Level('newcomer'), new Level('host', manual: true)], ['host_groups' => 'host']), new InMemoryTrustStore(), new MockClock());
        $policy = new TrustLevelCreationPolicy($levels, 'host_groups');

        self::assertSame('Creating a group opens at the trust level "host".', (string) $policy->refusal('ana'));
        $levels->grant('ana', 'host', 'staff', 'Hosts.');
        self::assertNull($policy->refusal('ana'));
    }

    public function testAPrivilegeTheLadderDoesNotNameOpensToNobody(): void
    {
        $policy = new TrustLevelCreationPolicy($this->trustLevels(), 'unknown');

        self::assertSame('No trust level opens the creation of a group.', (string) $policy->refusal('ana'));
    }
}
