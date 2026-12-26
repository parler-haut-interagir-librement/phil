<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Tests\Unit\Application;

use Phil\EditorialCalendar\AuthorId;
use Phil\EditorialCalendar\ItemState;
use Phil\EditorialCalendar\PlannedItem;
use Phil\EditorialCalendarBundle\Application\EditorialRights;
use Phil\EditorialCalendarBundle\Tests\Unit\Fixture\Access;
use Phil\EditorialCalendarBundle\Tests\Unit\Fixture\World;
use Phil\Resource\ResourceReference;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(EditorialRights::class)]
final class EditorialRightsTest extends TestCase
{
    /**
     * @param list<string> $planner   where who plans without publishing may take it
     * @param list<string> $publisher where who does both may
     */
    #[DataProvider('states')]
    public function testWhoMayDoWhat(ItemState $state, bool $byPlanner, array $planner, array $publisher): void
    {
        $item = $this->item($state);
        $next = static fn (Access $access): array => array_column(new EditorialRights($access)->nextStates($item), 'value');

        self::assertSame([$byPlanner, true, false, false], [
            new EditorialRights($this->access(publish: false))->mayChange($item),
            new EditorialRights($this->access())->mayChange($item),
            new EditorialRights($this->access(plan: false))->mayChange($item),
            new EditorialRights($this->access(plan: false, publish: false))->mayChange($item),
        ]);
        self::assertTrue(new EditorialRights($this->access())->mayMoveTo($item, ItemState::Published));
        self::assertFalse(new EditorialRights($this->access(publish: false))->mayMoveTo($item, ItemState::Published));
        self::assertSame([$planner, $publisher, []], [$next($this->access(publish: false)), $next($this->access()), $next($this->access(plan: false, publish: false))]);
    }

    /**
     * @return iterable<string, array{ItemState, bool, list<string>, list<string>}>
     */
    public static function states(): iterable
    {
        yield 'idea' => [ItemState::Idea, true, ['drafting', 'withdrawn'], ['drafting', 'withdrawn']];
        yield 'drafting' => [ItemState::Drafting, true, ['idea', 'ready', 'withdrawn'], ['idea', 'ready', 'withdrawn']];
        yield 'ready' => [ItemState::Ready, true, ['drafting', 'withdrawn'], ['drafting', 'scheduled', 'published', 'withdrawn']];
        yield 'scheduled' => [ItemState::Scheduled, false, [], ['ready', 'published', 'withdrawn']];
        yield 'published' => [ItemState::Published, false, [], ['withdrawn']];
        yield 'withdrawn' => [ItemState::Withdrawn, true, ['idea'], ['idea']];
    }

    public function testABatchTakesTheRightsOnEachOfItsItems(): void
    {
        [$draft, $scheduled] = [$this->item(ItemState::Drafting), $this->item(ItemState::Scheduled, 'Two')];
        $planner = new EditorialRights($this->access(publish: false));
        self::assertSame([true, true, false], [$planner->mayChangeBatch([]), $planner->mayChangeBatch([$draft]), $planner->mayChangeBatch([$draft, $scheduled])]);
        self::assertSame([true, true, false], [$planner->mayLeaveBatch([]), $planner->mayLeaveBatch([$draft]), $planner->mayLeaveBatch([$draft, $scheduled])]);
        self::assertSame([true, false], [$planner->mayPublishBatch([]), $planner->mayPublishBatch([$draft])]);
        self::assertSame(['idea', 'ready'], array_column($planner->nextStates($draft, [$draft, $scheduled]), 'value'), 'withdrawn, the others would go out');

        $access = $this->access();
        $access->reserved = ['Two'];

        $rights = new EditorialRights($access);
        self::assertSame([true, false, false], [$rights->mayPublishBatch([$draft]), $rights->mayPublishBatch([$draft, $scheduled]), $rights->mayLeaveBatch([$draft, $scheduled])]);
    }

    public function testAnItemOfABatchIsNotPublishedAlone(): void
    {
        $ready = $this->item(ItemState::Ready);
        self::assertSame([ItemState::Drafting, ItemState::Scheduled, ItemState::Withdrawn], new EditorialRights($this->access())->nextStates($ready, [$ready]));
    }

    private function access(bool $plan = true, bool $publish = true): Access
    {
        $access = new Access();
        [$access->plan, $access->publish] = [$plan, $publish];

        return $access;
    }

    private function item(ItemState $state, string $title = 'One'): PlannedItem
    {
        return PlannedItem::restore('item', ResourceReference::of('article', '1'), $title, 'en', new AuthorId('ada'), $state, World::at('2026-05-07'));
    }
}
