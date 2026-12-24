<?php

declare(strict_types=1);

namespace Phil\RoadmapBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use Phil\RoadmapBundle\Domain\Contract\RoadmapRepositoryInterface;
use Phil\RoadmapBundle\Domain\Enum\Horizon;
use Phil\RoadmapBundle\Domain\Enum\ItemState;
use Phil\RoadmapBundle\Domain\Model\IdeaLink;
use Phil\RoadmapBundle\Domain\Model\RoadmapItem;
use PHPUnit\Framework\TestCase;

/**
 * What every repository does, whatever keeps the rows.
 */
abstract class RepositoryContract extends TestCase
{
    protected const string T1 = '01JKA00000000000000000000A';

    protected const string T2 = '01JKA00000000000000000000B';

    protected const string T3 = '01JKA00000000000000000000C';

    protected const string T4 = '01JKA00000000000000000000D';

    protected const string D1 = '01JKD00000000000000000000A';

    protected const string D2 = '01JKD00000000000000000000B';

    protected const string D3 = '01JKD00000000000000000000C';

    abstract protected function store(): RoadmapRepositoryInterface;

    /** Forgets the objects loaded, so that the next reads come from the store. */
    abstract protected function refresh(): void;

    public function testAnItemIsKeptAndFound(): void
    {
        $item = $this->item(self::T1, '10:00');
        $item->countSupports(4);
        $item->ship('2.4', 'https://example.com/2.4', $this->at('11:00'));
        $this->store()->save($item);
        $this->refresh();
        $found = $this->store()->find(self::T1);

        self::assertNotNull($found);
        self::assertSame('Item 10:00', $found->title());
        self::assertSame(4, $found->supports());
        self::assertSame(ItemState::Shipped, $found->state());
        self::assertSame('https://example.com/2.4', $found->releaseUrl());
        self::assertEquals($this->at('11:00'), $found->closedAt());
        self::assertNull($this->store()->find(self::T2));
    }

    public function testAColumnSortsByTheSupportsThenTheOldestThenTheIdentifier(): void
    {
        $this->item(self::T1, '10:00');
        $this->item(self::T2, '09:00');
        $this->item(self::T3, '09:00');
        $this->item(self::T4, '08:00', supports: 7);
        $this->item('01JKA00000000000000000000H', '11:00');
        $this->item('01JKA00000000000000000000E', '08:00', horizon: Horizon::Now);
        $this->item('01JKA00000000000000000000F', '08:00', board: 'docs');
        $closed = $this->item('01JKA00000000000000000000G', '07:00', supports: 9);
        $closed->drop('No.', $this->at('11:00'));
        $this->store()->save($closed);
        $this->refresh();

        self::assertSame([self::T4, self::T2, self::T3, self::T1, '01JKA00000000000000000000H'], $this->ids($this->store()->column('product', Horizon::Next, 10, 0)));
        self::assertSame([self::T2, self::T3], $this->ids($this->store()->column('product', Horizon::Next, 2, 1)));
        self::assertSame(['01JKA00000000000000000000E'], $this->ids($this->store()->column('product', Horizon::Now, 10, 0)));
        self::assertSame([], $this->ids($this->store()->column('product', Horizon::Later, 10, 0)));
    }

    public function testTheClosedSortTheLatestFirstThenByIdentifier(): void
    {
        foreach ([[self::T1, '11:00'], [self::T2, '12:00'], [self::T3, '12:00'], ['01JKA00000000000000000000J', '10:30'], ['01JKA00000000000000000000K', '12:30']] as [$id, $at]) {
            $item = $this->item($id, '10:00');
            $item->ship('1.0', null, $this->at($at));
            $this->store()->save($item);
        }

        $dropped = $this->item(self::T4, '10:00');
        $dropped->drop('No.', $this->at('13:00'));
        $this->store()->save($dropped);
        $this->item('01JKA00000000000000000000E', '10:00');
        $this->refresh();

        self::assertSame(['01JKA00000000000000000000K', self::T2, self::T3, self::T1, '01JKA00000000000000000000J'], $this->ids($this->store()->closed('product', ItemState::Shipped, 10, 0)));
        self::assertSame([self::T2], $this->ids($this->store()->closed('product', ItemState::Shipped, 1, 1)));
        self::assertSame([self::T4], $this->ids($this->store()->closed('product', ItemState::Dropped, 10, 0)));
        self::assertSame([], $this->store()->closed('docs', ItemState::Shipped, 10, 0));
    }

    public function testAnIdeaIsLinkedOnce(): void
    {
        $this->item(self::T1, '10:00');
        $this->item(self::T2, '10:00');

        self::assertTrue($this->store()->link(new IdeaLink(self::D1, self::T1, 'ed', $this->at('10:01'))));
        self::assertFalse($this->store()->link(new IdeaLink(self::D1, self::T2, 'pm', $this->at('10:02'))));
        self::assertFalse($this->store()->link(new IdeaLink(self::D1, self::T1, 'pm', $this->at('10:02'))));
        $this->refresh();

        $link = $this->store()->linkOf(self::D1);
        self::assertNotNull($link);
        self::assertSame(self::T1, $link->itemId());
        self::assertSame('ed', $link->linkedBy());
        self::assertEquals($this->at('10:01'), $link->linkedAt());
        self::assertNull($this->store()->linkOf(self::D2));
        self::assertSame(1, $this->store()->countLinks(self::T1));
        self::assertSame(0, $this->store()->countLinks(self::T2));
    }

    public function testAnInstantGivenInAnotherZoneIsReadBackAsTheSameInstant(): void
    {
        $toronto = new DateTimeZone('America/Toronto');
        $item = new RoadmapItem(self::T1, 'product', 'Item', null, Horizon::Next, 'ed', $this->at('10:00')->setTimezone($toronto));
        $item->ship('2.4', null, $this->at('11:00')->setTimezone($toronto));
        $this->store()->save($item);
        $this->store()->link(new IdeaLink(self::D1, self::T1, 'ed', $this->at('10:01')->setTimezone($toronto)));
        $this->refresh();
        $found = $this->store()->find(self::T1);

        self::assertNotNull($found);
        self::assertEquals($this->at('10:00'), $found->createdAt());
        self::assertEquals($this->at('11:00'), $found->updatedAt());
        self::assertEquals($this->at('11:00'), $found->closedAt());
        self::assertEquals($this->at('10:01'), $this->store()->linkOf(self::D1)?->linkedAt());
    }

    public function testTheLinksOfAnItemTheOldestFirst(): void
    {
        $this->item(self::T1, '10:00');
        $this->store()->link(new IdeaLink(self::D2, self::T1, 'ed', $this->at('10:02')));
        $this->store()->link(new IdeaLink(self::D3, self::T1, 'ed', $this->at('10:01')));
        $this->store()->link(new IdeaLink(self::D1, self::T1, 'ed', $this->at('10:02')));
        $this->store()->link(new IdeaLink('01JKD00000000000000000000E', self::T1, 'ed', $this->at('10:00')));
        $this->store()->link(new IdeaLink('01JKD00000000000000000000F', self::T1, 'ed', $this->at('10:03')));
        $this->store()->link(new IdeaLink('01JKD00000000000000000000D', self::T2, 'ed', $this->at('10:00')));
        $this->refresh();

        self::assertSame(['01JKD00000000000000000000E', self::D3, self::D1, self::D2, '01JKD00000000000000000000F'], $this->ideas($this->store()->linksOf(self::T1, 10)));
        self::assertSame(['01JKD00000000000000000000E', self::D3], $this->ideas($this->store()->linksOf(self::T1, 2)));
        self::assertSame([self::D1, self::D3], array_keys($this->sorted($this->store()->linksAmong([self::D1, self::D3, '01JKD00000000000000000000Z']))));
        self::assertSame(self::T1, $this->store()->linksAmong([self::D1])[self::D1]->itemId());
        self::assertSame([], $this->store()->linksAmong([]));
    }

    public function testALinkIsDeletedFromItsItemOnly(): void
    {
        $this->item(self::T1, '10:00');
        $this->store()->link(new IdeaLink(self::D1, self::T1, 'ed', $this->at('10:01')));
        self::assertNotNull($this->store()->linkOf(self::D1));

        self::assertFalse($this->store()->unlink(self::T2, self::D1));
        self::assertNotNull($this->store()->linkOf(self::D1));
        self::assertTrue($this->store()->unlink(self::T1, self::D1));
        self::assertNull($this->store()->linkOf(self::D1));
        self::assertFalse($this->store()->unlink(self::T1, self::D1));
        self::assertTrue($this->store()->link(new IdeaLink(self::D1, self::T2, 'ed', $this->at('10:02'))));
    }

    public function testAnItemIsRemovedWithItsLinks(): void
    {
        $item = $this->item(self::T1, '10:00');
        $this->item(self::T2, '10:00');
        $this->store()->link(new IdeaLink(self::D1, self::T1, 'ed', $this->at('10:01')));
        $this->store()->link(new IdeaLink(self::D2, self::T2, 'ed', $this->at('10:01')));
        $this->store()->remove($item);
        $this->refresh();

        self::assertNull($this->store()->find(self::T1));
        self::assertNull($this->store()->linkOf(self::D1));
        self::assertNotNull($this->store()->find(self::T2));
        self::assertNotNull($this->store()->linkOf(self::D2));
    }

    public function testAnErasedMemberIsGivenToTheStandIn(): void
    {
        $this->item(self::T1, '10:00', author: 'ana');
        $this->item(self::T2, '10:00', author: 'bo');
        $this->store()->link(new IdeaLink(self::D1, self::T2, 'ana', $this->at('10:01')));
        $this->store()->link(new IdeaLink(self::D2, self::T2, 'bo', $this->at('10:01')));

        self::assertSame(2, $this->store()->reassign('ana', 'ghost'));
        $this->refresh();
        self::assertSame('ghost', $this->store()->find(self::T1)?->createdBy());
        self::assertSame('bo', $this->store()->find(self::T2)?->createdBy());
        self::assertSame('ghost', $this->store()->linkOf(self::D1)?->linkedBy());
        self::assertSame('bo', $this->store()->linkOf(self::D2)?->linkedBy());
        self::assertSame(0, $this->store()->reassign('ana', 'ghost'));
    }

    protected function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-12-04 '.$time.' UTC');
    }

    protected function item(string $id, string $at, string $board = 'product', Horizon $horizon = Horizon::Next, int $supports = 3, string $author = 'ed'): RoadmapItem
    {
        $item = new RoadmapItem($id, $board, 'Item '.$at, null, $horizon, $author, $this->at($at));
        $item->countSupports($supports);
        $this->store()->save($item);

        return $item;
    }

    /**
     * @param list<RoadmapItem> $items
     *
     * @return list<string>
     */
    private function ids(array $items): array
    {
        return array_map(static fn (RoadmapItem $item): string => $item->id(), $items);
    }

    /**
     * @param list<IdeaLink> $links
     *
     * @return list<string>
     */
    private function ideas(array $links): array
    {
        return array_map(static fn (IdeaLink $link): string => $link->ideaId(), $links);
    }

    /**
     * @param array<string, IdeaLink> $links
     *
     * @return array<string, IdeaLink>
     */
    private function sorted(array $links): array
    {
        ksort($links);

        return $links;
    }
}
