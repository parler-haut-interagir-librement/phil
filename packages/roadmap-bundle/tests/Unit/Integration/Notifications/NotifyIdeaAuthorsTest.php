<?php

declare(strict_types=1);

namespace Phil\RoadmapBundle\Tests\Unit\Integration\Notifications;

use Phil\IdeasBundle\Domain\Model\Idea;
use Phil\NotificationsBundle\Application\Handler\SendNotificationHandler;
use Phil\NotificationsBundle\Application\Message\SendNotification;
use Phil\NotificationsBundle\Application\Notifications;
use Phil\NotificationsBundle\Application\NotificationType;
use Phil\NotificationsBundle\Application\NotificationTypes;
use Phil\RoadmapBundle\Domain\Enum\Horizon;
use Phil\RoadmapBundle\Domain\Event\IdeaLinked;
use Phil\RoadmapBundle\Domain\Event\ItemDropped;
use Phil\RoadmapBundle\Domain\Event\ItemMoved;
use Phil\RoadmapBundle\Domain\Event\ItemShipped;
use Phil\RoadmapBundle\Integration\Notifications\NotifyIdeaAuthors;
use Phil\RoadmapBundle\Tests\Unit\Fixture\RecordingBus;
use Phil\RoadmapBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversClass(NotifyIdeaAuthors::class)]
final class NotifyIdeaAuthorsTest extends TestCase
{
    private World $world;

    private RecordingBus $bus;

    protected function setUp(): void
    {
        $this->world = new World();
        $this->bus = new RecordingBus();
        $this->listen(new NotifyIdeaAuthors($this->world->desk, $this->notifications()));
    }

    public function testTheAuthorIsToldTheirIdeaIsOnTheRoadmap(): void
    {
        $item = $this->world->item();
        $idea = $this->world->idea();

        $this->world->links->link('ed', $item->id(), $idea->id());

        self::assertSame([['phil_roadmap.idea_linked', ['ana'], 'phil_roadmap.item', $item->id(), ['idea' => $idea->id()], null]], $this->sent());
    }

    public function testEachAuthorIsToldOnceOfAMoveAShipmentAndADrop(): void
    {
        $item = $this->world->item();
        $this->linkIdeas($item->id(), 'ana', 'bob', 'ana');
        $dropped = $this->world->item('Plugins');
        $this->linkIdeas($dropped->id(), 'cy');
        $this->bus->messages = [];

        $this->world->roadmap->move('ed', $item->id(), Horizon::Now);
        $this->world->roadmap->ship('ed', $item->id(), '2.4');
        $this->world->roadmap->drop('ed', $dropped->id(), 'Out of scope.');

        self::assertSame([
            ['phil_roadmap.item_moved', ['ana'], 'phil_roadmap.item', $item->id(), ['from' => 'later', 'to' => 'now'], null],
            ['phil_roadmap.item_moved', ['bob'], 'phil_roadmap.item', $item->id(), ['from' => 'later', 'to' => 'now'], null],
            ['phil_roadmap.item_shipped', ['ana'], 'phil_roadmap.item', $item->id(), [], null],
            ['phil_roadmap.item_shipped', ['bob'], 'phil_roadmap.item', $item->id(), [], null],
            ['phil_roadmap.item_dropped', ['cy'], 'phil_roadmap.item', $dropped->id(), [], null],
        ], $this->sent());
    }

    public function testMembersWhoseIdentifiersLookLikeTheSameNumberAreEachTold(): void
    {
        $item = $this->world->item();
        $this->linkIdeas($item->id(), '10', '1e1');
        $this->bus->messages = [];

        $this->world->roadmap->ship('ed', $item->id(), '2.4');

        self::assertSame([
            ['phil_roadmap.item_shipped', ['10'], 'phil_roadmap.item', $item->id(), [], null],
            ['phil_roadmap.item_shipped', ['1e1'], 'phil_roadmap.item', $item->id(), [], null],
        ], $this->sent());
    }

    public function testNobodyIsToldOfAnItemWithoutIdeas(): void
    {
        $item = $this->world->item();

        $this->world->roadmap->move('ed', $item->id(), Horizon::Next);
        $this->world->roadmap->ship('ed', $item->id(), '2.4');

        self::assertSame([], $this->bus->messages);
    }

    public function testTheStandInAndTheIdeasGoneAreLeftOut(): void
    {
        $item = $this->world->item();
        $this->linkIdeas($item->id(), 'deleted-member');
        $kept = $this->world->idea(author: 'bob');
        $notify = new NotifyIdeaAuthors($this->world->desk, $this->notifications(), 'bob');

        $notify->onShipped(new ItemShipped($item->id(), ['01JKZZZZZZZZZZZZZZZZZZZZZZ', $kept->id()]));
        $notify->onDropped(new ItemDropped($item->id(), []));

        self::assertSame([], $this->bus->messages, 'the default stand-in, then "bob", the stand-in given');

        $notify = new NotifyIdeaAuthors($this->world->desk, $this->notifications(), 'ghost');
        $notify->onShipped(new ItemShipped($item->id(), [$kept->id()]));

        self::assertSame([['phil_roadmap.item_shipped', ['bob'], 'phil_roadmap.item', $item->id(), [], null]], $this->sent());
    }

    public function testAnAuthorANotificationCannotNameLeavesTheRoadmapChanged(): void
    {
        $item = $this->world->item();
        $idea = $this->world->idea(author: 'Zoé');

        $this->world->links->link('ed', $item->id(), $idea->id());

        self::assertSame([], $this->bus->messages);
        self::assertSame([$idea->id()], array_map(static fn (Idea $idea): string => $idea->id(), $this->world->links->ideasOf($item->id())));
    }

    public function testAnAuthorANotificationCannotNameDoesNotSilenceTheOthers(): void
    {
        $item = $this->world->item();
        $this->linkIdeas($item->id(), 'Zoé', 'bob');
        $this->bus->messages = [];

        $this->world->roadmap->ship('ed', $item->id(), '2.4');

        self::assertSame([['phil_roadmap.item_shipped', ['bob'], 'phil_roadmap.item', $item->id(), [], null]], $this->sent());
    }

    public function testTheTypesDeclared(): void
    {
        self::assertSame([
            'phil_roadmap.idea_linked' => ['channels' => ['site', 'email'], 'importance' => 'medium'],
            'phil_roadmap.item_moved' => ['channels' => ['site'], 'importance' => 'low'],
            'phil_roadmap.item_shipped' => ['channels' => ['site', 'email'], 'importance' => 'medium'],
            'phil_roadmap.item_dropped' => ['channels' => ['site', 'email'], 'importance' => 'medium'],
        ], NotifyIdeaAuthors::types());
    }

    private function linkIdeas(string $itemId, string ...$authors): void
    {
        foreach ($authors as $number => $author) {
            $idea = $this->world->idea(title: 'A numbered idea, '.$number, author: $author);
            $this->world->links->link('ed', $itemId, $idea->id());
        }
    }

    private function listen(NotifyIdeaAuthors $notify): void
    {
        $events = $this->world->events;
        $events->listen(IdeaLinked::class, static fn (object $event) => $event instanceof IdeaLinked ? $notify->onLinked($event) : null);
        $events->listen(ItemMoved::class, static fn (object $event) => $event instanceof ItemMoved ? $notify->onMoved($event) : null);
        $events->listen(ItemShipped::class, static fn (object $event) => $event instanceof ItemShipped ? $notify->onShipped($event) : null);
        $events->listen(ItemDropped::class, static fn (object $event) => $event instanceof ItemDropped ? $notify->onDropped($event) : null);
    }

    private function notifications(): Notifications
    {
        $types = array_map(static fn (string $key): NotificationType => new NotificationType($key), array_keys(NotifyIdeaAuthors::types()));
        // The bus takes the message, so the handler is never called.
        $handler = new ReflectionClass(SendNotificationHandler::class)->newInstanceWithoutConstructor();

        return new Notifications(new NotificationTypes(...$types), $handler, $this->bus);
    }

    /**
     * @return list<array{string, list<string>, ?string, ?string, array<string, int|string>, ?string}>
     */
    private function sent(): array
    {
        return array_map(static fn (SendNotification $message): array => [$message->type, $message->recipients, $message->subjectType, $message->subjectId, $message->data, $message->actor], $this->bus->messages);
    }
}
