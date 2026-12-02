<?php

declare(strict_types=1);

namespace Phil\UserBlocks\Tests\Unit;

use DateTimeImmutable;
use Phil\UserBlocks\Context;
use Phil\UserBlocks\FilterDefinition;
use Phil\UserBlocks\InMemoryUserBlocksStore;
use Phil\UserBlocks\Keyword;
use Phil\UserBlocks\KeywordFilter;
use Phil\UserBlocks\Restriction;
use Phil\UserBlocks\RestrictionLevel;
use Phil\UserBlocks\Target;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(InMemoryUserBlocksStore::class)]
final class InMemoryUserBlocksStoreTest extends TestCase
{
    private InMemoryUserBlocksStore $store;

    private DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->store = new InMemoryUserBlocksStore();
        $this->now = new DateTimeImmutable('2026-12-02 10:00:00');
    }

    public function testRestrictionsAreKeptByOwnerAndTarget(): void
    {
        $bob = $this->restriction('ada', Target::member('bob'));
        $group = $this->restriction('ada', Target::group('bob'));
        $this->store->save($bob);
        $this->store->save($group);

        self::assertSame($bob, $this->store->find('ada', Target::member('bob')));
        self::assertSame($group, $this->store->find('ada', Target::group('bob')));
        self::assertNull($this->store->find('cyd', Target::member('bob')));
        self::assertNull($this->store->find('ada', Target::member('cyd')));
        self::assertSame([$bob, $group], $this->store->restrictionsOf('ada'));
        self::assertSame([], $this->store->restrictionsOf('cyd'));
        self::assertSame(2, $this->store->countRestrictionsOf('ada'));
        self::assertSame(0, $this->store->countRestrictionsOf('cyd'));

        $blocked = $this->restriction('ada', Target::member('bob'), RestrictionLevel::Block);
        $this->store->save($blocked);
        self::assertSame([$blocked, $group], $this->store->restrictionsOf('ada'));

        $this->store->remove('ada', Target::member('bob'));
        $this->store->remove('cyd', Target::member('bob'));
        self::assertSame([$group], $this->store->restrictionsOf('ada'));
    }

    public function testBetweenGivesBothDirections(): void
    {
        $ada = $this->restriction('ada', Target::member('bob'));
        $bob = $this->restriction('bob', Target::member('ada'));
        $this->store->save($this->restriction('ada', Target::member('cyd')));
        $this->store->save($this->restriction('ada', Target::group('bob')));

        self::assertSame([], $this->store->between('ada', 'bob'));

        $this->store->save($bob);
        self::assertSame([$bob], $this->store->between('ada', 'bob'));

        $this->store->save($ada);
        self::assertSame([$ada, $bob], $this->store->between('ada', 'bob'));
        self::assertSame([$bob, $ada], $this->store->between('bob', 'ada'));
    }

    public function testRestrictionsOnTargetsByOwners(): void
    {
        $adaBob = $this->restriction('ada', Target::member('bob'));
        $adaGroup = $this->restriction('ada', Target::group('memes'));
        $cydBob = $this->restriction('cyd', Target::member('bob'));
        $this->store->save($adaBob);
        $this->store->save($adaGroup);
        $this->store->save($cydBob);
        $this->store->save($this->restriction('dan', Target::member('bob')));
        $this->store->save($this->restriction('ada', Target::domain('example.com')));

        self::assertSame([$adaBob, $adaGroup, $cydBob], $this->store->restrictionsOn([Target::member('bob'), Target::group('memes')], ['ada', 'cyd', 'eve']));
        self::assertSame([], $this->store->restrictionsOn([], ['ada']));
    }

    public function testFiltersAreKeptByOwnerAndIdentifier(): void
    {
        $one = $this->filter('1', 'ada');
        $two = $this->filter('2', 'ada');
        $other = $this->filter('1', 'bob');
        $this->store->saveFilter($one);
        $this->store->saveFilter($two);
        $this->store->saveFilter($other);

        self::assertSame($one, $this->store->findFilter('ada', '1'));
        self::assertSame($other, $this->store->findFilter('bob', '1'));
        self::assertNull($this->store->findFilter('ada', '3'));
        self::assertNull($this->store->findFilter('cyd', '1'));
        self::assertSame([$one, $two], $this->store->filtersOf('ada'));
        self::assertSame([], $this->store->filtersOf('cyd'));
        self::assertSame([$other, $one, $two], $this->store->filtersFor(['bob', 'cyd', 'ada']));

        $replaced = $this->filter('1', 'ada');
        $this->store->saveFilter($replaced);
        self::assertSame([$replaced, $two], $this->store->filtersOf('ada'));

        $this->store->removeFilter('ada', '1');
        $this->store->removeFilter('cyd', '1');
        self::assertSame([$two], $this->store->filtersOf('ada'));
        self::assertSame([$other], $this->store->filtersOf('bob'));
    }

    public function testForgettingAMember(): void
    {
        $this->store->save($this->restriction('ada', Target::member('bob')));
        $this->store->save($this->restriction('bob', Target::member('ada')));
        $this->store->save($this->restriction('bob', Target::group('ada')));
        $this->store->save($cyd = $this->restriction('cyd', Target::member('dan')));
        $this->store->saveFilter($this->filter('1', 'ada'));
        $this->store->saveFilter($bob = $this->filter('1', 'bob'));

        $this->store->forget('ada');

        self::assertSame([], $this->store->restrictionsOf('ada'));
        self::assertSame(['group:ada'], array_map(static fn (Restriction $restriction): string => $restriction->target->key(), $this->store->restrictionsOf('bob')));
        self::assertSame([$cyd], $this->store->restrictionsOf('cyd'));
        self::assertSame([], $this->store->filtersOf('ada'));
        self::assertSame([$bob], $this->store->filtersOf('bob'));
    }

    public function testPurgingRemovesWhatEnded(): void
    {
        $this->store->save($this->restriction('ada', Target::member('bob'), until: $this->now));
        $this->store->save($kept = $this->restriction('ada', Target::member('cyd'), until: $this->now->modify('+1 second')));
        $this->store->save($forGood = $this->restriction('bob', Target::member('cyd')));
        $this->store->save($this->restriction('bob', Target::member('ada'), until: $this->now->modify('-1 day')));
        $this->store->saveFilter($this->filter('1', 'ada', $this->now));
        $this->store->saveFilter($filter = $this->filter('2', 'ada', $this->now->modify('+1 second')));
        $this->store->saveFilter($this->filter('3', 'bob', $this->now->modify('-1 second')));

        self::assertSame(4, $this->store->purgeExpired($this->now));
        self::assertSame([$kept], $this->store->restrictionsOf('ada'));
        self::assertSame([$forGood], $this->store->restrictionsOf('bob'));
        self::assertSame([$filter], $this->store->filtersOf('ada'));
        self::assertSame([], $this->store->filtersOf('bob'));
        self::assertSame(0, $this->store->purgeExpired($this->now));
    }

    private function restriction(string $owner, Target $target, RestrictionLevel $level = RestrictionLevel::Mute, ?DateTimeImmutable $until = null): Restriction
    {
        return new Restriction($owner, $target, $level, $this->now->modify('-1 day'), $until);
    }

    private function filter(string $id, string $owner, ?DateTimeImmutable $until = null): KeywordFilter
    {
        return new KeywordFilter($id, $owner, new FilterDefinition('T', [new Keyword('x')], [Context::Feed]), $this->now->modify('-1 day'), $until);
    }
}
