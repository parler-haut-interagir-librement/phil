<?php

declare(strict_types=1);

namespace Phil\CommerceQuickOrderBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceQuickOrderBundle\Domain\Contract\ShoppingListRepository;
use Phil\CommerceQuickOrderBundle\Domain\Exception\QuickOrderRefused;
use Phil\CommerceQuickOrderBundle\Domain\ShoppingList;
use PHPUnit\Framework\TestCase;

/**
 * What every shopping list store answers alike.
 */
abstract class ShoppingListRepositoryContract extends TestCase
{
    abstract protected function lists(): ShoppingListRepository;

    public function testAListReadsBackAsItWasSaved(): void
    {
        $at = new DateTimeImmutable('2026-12-08T12:00:00.123456-05:00');
        $list = ShoppingList::create('account-1', 'Décembre « jeux »', $at);
        $list->set(SellableReference::of('product', 'GAME/FR'), 2, $at);
        $list->set(SellableReference::of('product', 'DICE'), 9_999, $at->modify('+1 hour'));
        $this->lists()->save($list);

        $read = $this->lists()->find($list->id);

        self::assertNotNull($read);
        self::assertSame('account-1', $read->owner);
        self::assertSame('Décembre « jeux »', $read->name());
        self::assertEquals($list->lines(), $read->lines());
        self::assertEquals($at, $read->createdAt);
        self::assertEquals($at->modify('+1 hour'), $read->changedAt());
        self::assertSame(1, $read->version());
        self::assertSame(1, $list->version());
    }

    public function testAnEmptyListReadsBackEmpty(): void
    {
        $list = ShoppingList::create('account-1', 'Empty', new DateTimeImmutable('2026-12-08T12:00:00Z'));
        $this->lists()->save($list);

        self::assertSame([], $this->lists()->find($list->id)?->lines());
    }

    public function testAnUnknownListIsNull(): void
    {
        self::assertNull($this->lists()->find(str_repeat('0', 32)));
    }

    public function testEachSaveMovesTheVersionOn(): void
    {
        $at = new DateTimeImmutable('2026-12-08T12:00:00Z');
        $list = ShoppingList::create('account-1', 'December', $at);
        $this->lists()->save($list);
        $list->rename('January', $at);
        $this->lists()->save($list);

        $read = $this->lists()->find($list->id);
        self::assertSame(2, $read?->version());
        self::assertSame('January', $read->name());
    }

    public function testAStaleCopyIsRefused(): void
    {
        $at = new DateTimeImmutable('2026-12-08T12:00:00Z');
        $list = ShoppingList::create('account-1', 'December', $at);
        $this->lists()->save($list);
        $first = $this->lists()->find($list->id);
        $second = $this->lists()->find($list->id);
        self::assertNotNull($first);
        self::assertNotNull($second);
        $first->rename('First', $at);
        $this->lists()->save($first);
        $second->rename('Second', $at);

        try {
            $this->lists()->save($second);
            self::fail('The stale copy is refused.');
        } catch (QuickOrderRefused $quickOrderRefused) {
            self::assertSame(\sprintf('The shopping list %s was changed meanwhile: read it again.', $list->id), $quickOrderRefused->getMessage());
        }

        self::assertSame('First', $this->lists()->find($list->id)?->name());
        self::assertSame(1, $second->version());
    }

    public function testAListRemovedMeanwhileIsNotWrittenAgain(): void
    {
        $at = new DateTimeImmutable('2026-12-08T12:00:00Z');
        $list = ShoppingList::create('account-1', 'December', $at);
        $this->lists()->save($list);
        $this->lists()->remove($list);

        self::assertNull($this->lists()->find($list->id));

        $this->expectException(QuickOrderRefused::class);

        $this->lists()->save($list);
    }

    public function testTheListsOfAnOwnerComeOldestFirstUpToTheLimit(): void
    {
        $at = new DateTimeImmutable('2026-12-08T12:00:00Z');
        $second = ShoppingList::stored(str_repeat('b', 32), 'account-1', 'Second', [], $at->modify('+1 minute'), $at, 0);
        $firstB = ShoppingList::stored(str_repeat('b', 31).'c', 'account-1', 'First B', [], $at, $at, 0);
        $firstA = ShoppingList::stored(str_repeat('a', 32), 'account-1', 'First A', [], $at, $at, 0);
        $other = ShoppingList::create('account-2', 'Other', $at);

        foreach ([$second, $firstB, $firstA, $other] as $list) {
            $this->lists()->save($list);
        }

        $names = static fn (array $lists): array => array_map(static fn (ShoppingList $list): string => $list->name(), $lists);

        self::assertSame(['First A', 'First B', 'Second'], $names($this->lists()->listsOf('account-1')));
        self::assertSame(['First A', 'First B'], $names($this->lists()->listsOf('account-1', 2)));
        self::assertSame([], $this->lists()->listsOf('account-1', 0));
        self::assertSame([], $this->lists()->listsOf('account-1', -1));
        self::assertSame(3, $this->lists()->countOf('account-1'));
        self::assertSame(1, $this->lists()->countOf('account-2'));
        self::assertSame(0, $this->lists()->countOf('account-3'));
    }

    public function testAtMostAHundredListsComeWithoutALimit(): void
    {
        $at = new DateTimeImmutable('2026-12-08T12:00:00Z');

        for ($i = 0; $i <= 100; ++$i) {
            $this->lists()->save(ShoppingList::stored(\sprintf('%032d', $i), 'account-1', 'List '.$i, [], $at, $at, 0));
        }

        self::assertCount(100, $this->lists()->listsOf('account-1'));
        self::assertSame(101, $this->lists()->countOf('account-1'));
    }

    public function testSavingOrRemovingAListLeavesTheOthersAsTheyAre(): void
    {
        $at = new DateTimeImmutable('2026-12-08T12:00:00Z');
        $kept = ShoppingList::create('account-1', 'Kept', $at);
        $changed = ShoppingList::create('account-1', 'Changed', $at);
        $this->lists()->save($kept);
        $this->lists()->save($changed);
        $changed->rename('Renamed', $at);
        $this->lists()->save($changed);

        self::assertSame('Kept', $this->lists()->find($kept->id)?->name());
        self::assertSame(1, $this->lists()->find($kept->id)->version());

        $this->lists()->remove($changed);

        self::assertNotNull($this->lists()->find($kept->id));
        self::assertNull($this->lists()->find($changed->id));
    }
}
