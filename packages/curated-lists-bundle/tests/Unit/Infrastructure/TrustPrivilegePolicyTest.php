<?php

declare(strict_types=1);

namespace Phil\CuratedListsBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\CuratedLists\Access;
use Phil\CuratedLists\CuratedList;
use Phil\CuratedLists\ListDefinition;
use Phil\CuratedListsBundle\Infrastructure\Policy\TrustPrivilegePolicy;
use Phil\TrustLevels\InMemoryTrustStore;
use Phil\TrustLevels\Level;
use Phil\TrustLevels\TrustLadder;
use Phil\TrustLevels\TrustLevels;
use Phil\TrustLevels\TrustState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(TrustPrivilegePolicy::class)]
final class TrustPrivilegePolicyTest extends TestCase
{
    public function testTheMembersWhoseLevelOpensThePrivilegeContribute(): void
    {
        $trust = $this->trust();

        self::assertTrue(new TrustPrivilegePolicy($trust, 'contribute')->mayContribute('regular', $this->list()));
        self::assertTrue(new TrustPrivilegePolicy($trust, 'contribute')->mayContribute('leader', $this->list()), 'A higher level opens what a lower one opens.');
        self::assertFalse(new TrustPrivilegePolicy($trust, 'contribute')->mayContribute('newcomer', $this->list()));
    }

    public function testAPrivilegeTheLadderDoesNotNameIsAllowedToNobody(): void
    {
        self::assertFalse(new TrustPrivilegePolicy($this->trust(), 'vote')->mayContribute('leader', $this->list()));
    }

    public function testAMemberTrustLevelsCannotNameIsRefused(): void
    {
        self::assertFalse(new TrustPrivilegePolicy($this->trust(), 'contribute')->mayContribute("regular\n", $this->list()));
    }

    private function trust(): TrustLevels
    {
        $clock = new MockClock('2026-12-10 09:30:00 UTC');
        $store = new InMemoryTrustStore();
        $store->save(new TrustState('regular', 'member', $clock->now()));
        $store->save(new TrustState('leader', 'leader', $clock->now()));

        return new TrustLevels(new TrustLadder([new Level('basic'), new Level('member', manual: true), new Level('leader', manual: true)], ['contribute' => 'member']), $store, $clock);
    }

    private function list(): CuratedList
    {
        $at = new DateTimeImmutable('2026-12-10 09:30:00 UTC');

        return new CuratedList('01JEZ0000000000000000000AA', 'owner', new ListDefinition('Games', '', Access::Open), [], $at, $at);
    }
}
