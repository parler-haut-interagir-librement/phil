<?php

declare(strict_types=1);

namespace Phil\RoadmapBundle\Tests\Unit\Application;

use Phil\RoadmapBundle\Application\RoadmapMaintenance;
use Phil\RoadmapBundle\Application\RoadmapPages;
use Phil\RoadmapBundle\Domain\Enum\Horizon;
use Phil\RoadmapBundle\Domain\Exception\InvalidRoadmapItem;
use Phil\RoadmapBundle\Domain\Model\RoadmapItem;
use Phil\RoadmapBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\RoadmapBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RoadmapPages::class)]
#[CoversClass(RoadmapMaintenance::class)]
final class RoadmapPagesTest extends TestCase
{
    use AssertsThrown;

    public function testTheColumnsAreOrderedByTheSupportsOfTheirIdeas(): void
    {
        $world = new World();
        $quiet = $world->item('Quiet item', Horizon::Next);
        $loud = $world->item('Loud item', Horizon::Next);
        $now = $world->item('Being done', Horizon::Now);
        $later = $world->item('Some day');
        $world->item('Elsewhere', Horizon::Next, 'docs');
        $shipped = $world->item('Shipped item', Horizon::Next);
        $world->roadmap->ship('ed', $shipped->id(), '1.0');
        $idea = $world->idea();
        $world->support($idea, 'bo', 'cy');
        $world->links->link('ed', $loud->id(), $idea->id());

        $columns = $world->pages->columns('product');

        self::assertSame([$now->id()], $this->ids($columns['now']));
        self::assertSame([$loud->id(), $quiet->id()], $this->ids($columns['next']));
        self::assertSame([$later->id()], $this->ids($columns['later']));
        self::assertSame(['now', 'next', 'later'], array_keys($columns));
        self::assertSame([$quiet->id()], $this->ids($world->pages->column('product', Horizon::Next, 1, 1)));
        self::assertSame([$loud->id()], $this->ids($world->pages->columns('product', 1)['next']));
        self::assertSame($loud->id(), $world->pages->get($loud->id())->id());
    }

    public function testTheShippedAndTheDroppedTheLatestFirst(): void
    {
        $world = new World();
        $first = $world->item('First shipped');
        $second = $world->item('Second shipped');
        $dropped = $world->item('Dropped item');
        $world->roadmap->ship('ed', $first->id(), '1.0');
        $world->clock->modify('+1 minute');
        $world->roadmap->ship('ed', $second->id(), '1.1');
        $world->roadmap->drop('ed', $dropped->id(), 'No.');

        self::assertSame([$second->id(), $first->id()], $this->ids($world->pages->shipped('product')));
        self::assertSame([$first->id()], $this->ids($world->pages->shipped('product', 1, 1)));
        self::assertSame([$dropped->id()], $this->ids($world->pages->dropped('product')));
        self::assertSame([], $world->pages->dropped('product', 10, 1));
        self::assertSame([], $world->pages->shipped('docs'));
    }

    public function testTheListingsReturnFiftyItemsByDefault(): void
    {
        $world = new World();

        for ($i = 0; $i < 51; ++$i) {
            $world->item('Next item '.$i, Horizon::Next);
            $world->roadmap->ship('ed', $world->item('Shipped item '.$i)->id(), '1.0');
            $world->roadmap->drop('ed', $world->item('Dropped item '.$i)->id(), 'No.');
        }

        self::assertCount(50, $world->pages->columns('product')['next']);
        self::assertCount(50, $world->pages->column('product', Horizon::Next));
        self::assertCount(50, $world->pages->shipped('product'));
        self::assertCount(50, $world->pages->dropped('product'));
    }

    public function testTheListingsAreBounded(): void
    {
        $world = new World();

        foreach ([
            static fn (): array => $world->pages->columns('product', 201),
            static fn (): array => $world->pages->column('product', Horizon::Now, 10, -1),
            static fn (): array => $world->pages->shipped('product', 0),
            static fn (): array => $world->pages->dropped('product', 201),
            static fn (): array => $world->pages->column('a b', Horizon::Now),
            static fn (): array => $world->pages->shipped('a b'),
            static fn (): array => $world->pages->dropped('a b'),
        ] as $listing) {
            self::assertThrown(InvalidRoadmapItem::class, null, $listing);
        }
    }

    public function testWhoEdits(): void
    {
        $world = new World();

        self::assertTrue($world->pages->edits('ed', 'docs'));
        self::assertTrue($world->pages->edits('pm', 'product'));
        self::assertFalse($world->pages->edits('pm', 'docs'));
        self::assertFalse($world->pages->edits('mod', 'product'));

        $this->expectException(InvalidRoadmapItem::class);
        $world->pages->edits('pm', 'a b');
    }

    public function testTheMemberOfEditsIsChecked(): void
    {
        $this->expectException(InvalidRoadmapItem::class);
        new World()->pages->edits('a@b', 'product');
    }

    public function testTheCountsOfABoardAreReadAgain(): void
    {
        $world = new World(listening: false);
        $items = [$world->item('Now item', Horizon::Now), $world->item('Next item', Horizon::Next), $world->item('Later item')];
        $untouched = $world->item('Untouched item');
        $other = $world->item('Elsewhere', Horizon::Now, 'docs');
        $ideas = [];

        foreach ($items as $i => $item) {
            $ideas[$i] = $world->idea(title: 'An idea number '.$i);
            $world->links->link('ed', $item->id(), $ideas[$i]->id());
            $world->support($ideas[$i], 'bo');
        }

        $otherIdea = $world->idea('docs');
        $world->links->link('ed', $other->id(), $otherIdea->id());
        $world->support($otherIdea, 'bo');

        self::assertSame(0, $world->freshItem($items[0])->supports());
        self::assertSame(3, $world->maintenance->recount('product'));
        self::assertSame(1, $world->freshItem($items[0])->supports());
        self::assertSame(1, $world->freshItem($items[1])->supports());
        self::assertSame(1, $world->freshItem($items[2])->supports());
        self::assertSame(0, $world->freshItem($untouched)->supports());
        self::assertSame(0, $world->freshItem($other)->supports());
        self::assertSame(0, $world->maintenance->recount('product'));

        $this->expectException(InvalidRoadmapItem::class);
        $world->maintenance->recount('a b');
    }

    public function testAnErasedMemberIsForgotten(): void
    {
        $world = new World();
        $item = $world->item();
        $world->links->link('ed', $item->id(), $world->idea()->id());

        self::assertSame(2, $world->maintenance->forget('ed'));
        self::assertSame('ghost', $world->freshItem($item)->createdBy());
        self::assertSame(0, $world->maintenance->forget('ed'));

        $this->expectException(InvalidRoadmapItem::class);
        $world->maintenance->forget('a@b');
    }

    public function testTheStandInIsChecked(): void
    {
        self::assertSame('deleted-member', RoadmapMaintenance::STAND_IN);

        $this->expectException(InvalidRoadmapItem::class);
        new RoadmapMaintenance(new World()->desk, 'a@b');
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
}
