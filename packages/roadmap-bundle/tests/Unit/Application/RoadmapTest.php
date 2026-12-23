<?php

declare(strict_types=1);

namespace Phil\RoadmapBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\IdeasBundle\Domain\Enum\IdeaStatus;
use Phil\RoadmapBundle\Application\IdeaStatusSync;
use Phil\RoadmapBundle\Application\Roadmap;
use Phil\RoadmapBundle\Application\RoadmapDesk;
use Phil\RoadmapBundle\Domain\Enum\Horizon;
use Phil\RoadmapBundle\Domain\Enum\ItemState;
use Phil\RoadmapBundle\Domain\Event\ItemDeleted;
use Phil\RoadmapBundle\Domain\Event\ItemDropped;
use Phil\RoadmapBundle\Domain\Event\ItemMoved;
use Phil\RoadmapBundle\Domain\Event\ItemPlanned;
use Phil\RoadmapBundle\Domain\Event\ItemReopened;
use Phil\RoadmapBundle\Domain\Event\ItemRevised;
use Phil\RoadmapBundle\Domain\Event\ItemShipped;
use Phil\RoadmapBundle\Domain\Exception\ActionNotAllowed;
use Phil\RoadmapBundle\Domain\Exception\InvalidRoadmapItem;
use Phil\RoadmapBundle\Domain\Exception\RoadmapItemNotFound;
use Phil\RoadmapBundle\Domain\Model\RoadmapItem;
use Phil\RoadmapBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\RoadmapBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Roadmap::class)]
#[CoversClass(RoadmapDesk::class)]
#[CoversClass(IdeaStatusSync::class)]
final class RoadmapTest extends TestCase
{
    use AssertsThrown;

    private const string EVENTS = 'Phil\RoadmapBundle\Domain\Event\\';

    public function testAnEditorPlansAnItemInTheLaterColumnByDefault(): void
    {
        $world = new World();
        $item = $world->roadmap->plan('ed', 'product', '  Dark mode  ', '  For the night.  ');

        self::assertSame('Dark mode', $item->title());
        self::assertSame('For the night.', $item->summary());
        self::assertSame(Horizon::Later, $item->horizon());
        self::assertSame(ItemState::Open, $item->state());
        self::assertSame('ed', $item->createdBy());
        self::assertEquals(new DateTimeImmutable('2026-12-04 10:00:00 UTC'), $item->createdAt());
        self::assertEquals($item, $world->freshItem($item));
        self::assertEquals([new ItemPlanned($item->id(), 'product', 'later')], $world->events->of(self::EVENTS));
    }

    public function testAnEditorOfOneBoardPlansThereOnly(): void
    {
        $world = new World();

        self::assertSame(Horizon::Now, $world->roadmap->plan('pm', 'product', 'Dark mode', null, Horizon::Now)->horizon());

        self::assertThrown(ActionNotAllowed::class, 'Only an editor of the roadmap plans an item.', static fn (): RoadmapItem => $world->roadmap->plan('pm', 'docs', 'Dark mode'));
    }

    public function testTheValuesAreCheckedBeforeTheEditor(): void
    {
        $world = new World();

        $this->expectException(InvalidRoadmapItem::class);
        $world->roadmap->plan('a@b', 'product', 'Dark mode');
    }

    public function testTheBoardIsChecked(): void
    {
        $this->expectException(InvalidRoadmapItem::class);
        new World()->roadmap->plan('ed', 'a board', 'Dark mode');
    }

    public function testAnEditorRevisesAnItem(): void
    {
        $world = new World();
        $item = $world->item();
        $world->events->clear();
        $revised = $world->roadmap->revise('pm', $item->id(), 'Dark and light modes', 'Both.');

        self::assertSame('Dark and light modes', $world->freshItem($item)->title());
        self::assertSame('Both.', $world->freshItem($item)->summary());
        self::assertEquals(new DateTimeImmutable('2026-12-04 10:01:00 UTC'), $revised->updatedAt());
        self::assertEquals([new ItemRevised($item->id())], $world->events->of(self::EVENTS));
    }

    public function testOnlyAnEditorRevises(): void
    {
        $world = new World();
        $item = $world->item();

        self::assertThrown(ActionNotAllowed::class, 'Only an editor of the roadmap revises an item.', static fn (): RoadmapItem => $world->roadmap->revise('mod', $item->id(), 'Dark and light modes'));
    }

    public function testAnUnknownItem(): void
    {
        self::assertThrown(RoadmapItemNotFound::class, 'No roadmap item "01JKA00000000000000000000A".', static fn (): RoadmapItem => new World()->roadmap->revise('ed', '01JKA00000000000000000000A', 'Dark mode'));
    }

    public function testAnItemMovesToAnotherColumn(): void
    {
        $world = new World();
        $item = $world->item();
        $world->events->clear();
        $world->roadmap->move('pm', $item->id(), Horizon::Next);

        self::assertSame(Horizon::Next, $world->freshItem($item)->horizon());
        self::assertEquals([new ItemMoved($item->id(), 'later', 'next')], $world->events->of(self::EVENTS));
    }

    public function testOnlyAnEditorMoves(): void
    {
        $world = new World();
        $item = $world->item();

        self::assertThrown(ActionNotAllowed::class, 'Only an editor of the roadmap moves an item.', static fn (): RoadmapItem => $world->roadmap->move('mod', $item->id(), Horizon::Next));
    }

    public function testAnItemShipsWithItsIdeasNamed(): void
    {
        $world = new World();
        $item = $world->item();
        $first = $world->idea();
        $second = $world->idea(title: 'A darker theme for the editor');
        $world->links->link('ed', $item->id(), $first->id());
        $world->links->link('ed', $item->id(), $second->id());
        $world->events->clear();
        $world->roadmap->ship('pm', $item->id(), '2.4', 'https://example.com/releases/2.4');

        $fresh = $world->freshItem($item);

        self::assertSame(ItemState::Shipped, $fresh->state());
        self::assertSame('2.4', $fresh->release());
        self::assertSame('https://example.com/releases/2.4', $fresh->releaseUrl());
        self::assertEquals(new DateTimeImmutable('2026-12-04 10:03:00 UTC'), $fresh->closedAt());
        self::assertEquals([new ItemShipped($item->id(), [$first->id(), $second->id()])], $world->events->of(self::EVENTS));
        self::assertSame(IdeaStatus::Open, $world->fresh($first)->status(), 'The statuses follow only when asked.');
    }

    public function testOnlyAnEditorShips(): void
    {
        $world = new World();
        $item = $world->item();

        self::assertThrown(ActionNotAllowed::class, 'Only an editor of the roadmap ships an item.', static fn (): RoadmapItem => $world->roadmap->ship('mod', $item->id(), '2.4'));
    }

    public function testAnItemIsDroppedWithItsReason(): void
    {
        $world = new World();
        $item = $world->item();
        $idea = $world->idea();
        $world->links->link('ed', $item->id(), $idea->id());
        $world->events->clear();
        $world->roadmap->drop('pm', $item->id(), 'The editor is being replaced.');

        $fresh = $world->freshItem($item);

        self::assertSame(ItemState::Dropped, $fresh->state());
        self::assertSame('The editor is being replaced.', $fresh->reason());
        self::assertEquals([new ItemDropped($item->id(), [$idea->id()])], $world->events->of(self::EVENTS));
    }

    public function testOnlyAnEditorDrops(): void
    {
        $world = new World();
        $item = $world->item();

        self::assertThrown(ActionNotAllowed::class, 'Only an editor of the roadmap drops an item.', static fn (): RoadmapItem => $world->roadmap->drop('mod', $item->id(), 'No.'));
    }

    public function testAClosedItemIsReopened(): void
    {
        $world = new World();
        $item = $world->item(horizon: Horizon::Next);
        $world->roadmap->drop('ed', $item->id(), 'Not now.');
        $world->events->clear();
        $world->roadmap->reopen('pm', $item->id());

        self::assertSame(ItemState::Open, $world->freshItem($item)->state());
        self::assertSame(Horizon::Next, $world->freshItem($item)->horizon());
        self::assertEquals([new ItemReopened($item->id(), 'next')], $world->events->of(self::EVENTS));

        $world->roadmap->ship('ed', $item->id(), '3.0');
        $world->roadmap->reopen('ed', $item->id(), Horizon::Now);

        self::assertSame(Horizon::Now, $world->freshItem($item)->horizon());
        self::assertNull($world->freshItem($item)->release());
    }

    public function testOnlyAnEditorReopens(): void
    {
        $world = new World();
        $item = $world->item();
        $world->roadmap->drop('ed', $item->id(), 'Not now.');

        self::assertThrown(ActionNotAllowed::class, 'Only an editor of the roadmap reopens an item.', static fn (): RoadmapItem => $world->roadmap->reopen('mod', $item->id()));
    }

    public function testAnItemIsDeletedWithItsLinksAndTheIdeasStay(): void
    {
        $world = new World();
        $item = $world->item();
        $idea = $world->idea();
        $world->links->link('ed', $item->id(), $idea->id());
        $world->events->clear();
        $world->roadmap->delete('pm', $item->id());

        self::assertNull($world->store->find($item->id()));
        self::assertNull($world->store->linkOf($idea->id()));
        self::assertSame($idea->id(), $world->fresh($idea)->id());
        self::assertEquals([new ItemDeleted($item->id(), 'product')], $world->events->of(self::EVENTS));
    }

    public function testOnlyAnEditorDeletes(): void
    {
        $world = new World();
        $item = $world->item();

        self::assertThrown(ActionNotAllowed::class, 'Only an editor of the roadmap deletes an item.', static fn () => $world->roadmap->delete('mod', $item->id()));
    }

    public function testWithoutADispatcherNothingIsDispatched(): void
    {
        $world = new World(dispatching: false);
        $item = $world->item();
        $world->roadmap->revise('ed', $item->id(), 'Dark mode, again');
        $world->roadmap->move('ed', $item->id(), Horizon::Now);
        $world->roadmap->ship('ed', $item->id(), '1.0');
        $world->roadmap->reopen('ed', $item->id());
        $world->roadmap->drop('ed', $item->id(), 'No.');
        $world->roadmap->delete('ed', $item->id());

        self::assertSame([], $world->events->of(self::EVENTS));
    }

    public function testTheStatusesOfTheIdeasFollowTheRoadmapWhenAsked(): void
    {
        $world = new World(sync: true);
        $item = $world->item(horizon: Horizon::Next);
        $idea = $world->idea();
        $declined = $world->idea(title: 'Another dark theme idea');
        $world->statuses->change('mod', $declined->id(), IdeaStatus::Declined, 'Not for us.');
        $world->links->link('ed', $item->id(), $idea->id());
        $world->links->link('ed', $item->id(), $declined->id());

        self::assertSame(IdeaStatus::Planned, $world->fresh($idea)->status());
        self::assertSame(IdeaStatus::Declined, $world->fresh($declined)->status(), 'An idea no longer considered is never brought back.');

        $world->roadmap->move('ed', $item->id(), Horizon::Now);
        self::assertSame(IdeaStatus::InProgress, $world->fresh($idea)->status());

        $world->roadmap->move('ed', $item->id(), Horizon::Later);
        self::assertSame(IdeaStatus::Planned, $world->fresh($idea)->status());

        $world->roadmap->drop('ed', $item->id(), 'Not now.');
        self::assertSame(IdeaStatus::Planned, $world->fresh($idea)->status(), 'A dropped item leaves its ideas as they are.');

        $world->roadmap->reopen('ed', $item->id(), Horizon::Now);
        self::assertSame(IdeaStatus::InProgress, $world->fresh($idea)->status());

        $world->roadmap->ship('ed', $item->id(), '2.4');
        self::assertSame(IdeaStatus::Done, $world->fresh($idea)->status());
        self::assertSame(IdeaStatus::Declined, $world->fresh($declined)->status());
    }

    public function testAnEditorWhoDoesNotModerateTheIdeasChangesNothingWhenTheyFollow(): void
    {
        $world = new World(sync: true);
        $item = $world->item();

        try {
            $world->roadmap->move('pm', $item->id(), Horizon::Now);
            self::fail('The move went through.');
        } catch (ActionNotAllowed $actionNotAllowed) {
            self::assertSame('The member does not moderate the ideas of the board, whose statuses follow the roadmap.', $actionNotAllowed->getMessage());
        }

        self::assertSame(Horizon::Later, $world->freshItem($item)->horizon());

        foreach ([
            static fn (): RoadmapItem => $world->roadmap->ship('pm', $item->id(), '1.0'),
            static fn (): RoadmapItem => $world->links->link('pm', $item->id(), $world->idea()->id()),
        ] as $actionNotAllowed) {
            try {
                $actionNotAllowed();
                self::fail('The change went through.');
            } catch (ActionNotAllowed) {
            }
        }

        self::assertTrue($world->freshItem($item)->isOpen());
        self::assertSame(0, $world->store->countLinks($item->id()));

        $world->roadmap->drop('pm', $item->id(), 'Dropping needs no moderator of the ideas.');
        $this->expectException(ActionNotAllowed::class);
        $world->roadmap->reopen('pm', $item->id());
    }

    public function testTheTargetOfEachState(): void
    {
        $world = new World();
        $item = $world->item(horizon: Horizon::Now);

        self::assertSame(IdeaStatus::InProgress, IdeaStatusSync::target($item));
        $world->roadmap->move('ed', $item->id(), Horizon::Next);
        self::assertSame(IdeaStatus::Planned, IdeaStatusSync::target($world->freshItem($item)));
        $world->roadmap->ship('ed', $item->id(), '1.0');
        self::assertSame(IdeaStatus::Done, IdeaStatusSync::target($world->freshItem($item)));
        $world->roadmap->reopen('ed', $item->id());
        $world->roadmap->drop('ed', $item->id(), 'No.');
        self::assertNull(IdeaStatusSync::target($world->freshItem($item)));
    }
}
