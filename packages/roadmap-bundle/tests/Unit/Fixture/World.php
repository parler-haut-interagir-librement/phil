<?php

declare(strict_types=1);

namespace Phil\RoadmapBundle\Tests\Unit\Fixture;

use LogicException;
use Phil\IdeasBundle\Application\IdeaBox;
use Phil\IdeasBundle\Application\Ideas;
use Phil\IdeasBundle\Application\Merges;
use Phil\IdeasBundle\Application\Statuses;
use Phil\IdeasBundle\Application\Supports;
use Phil\IdeasBundle\Domain\Event\IdeaDeleted;
use Phil\IdeasBundle\Domain\Event\IdeaMerged;
use Phil\IdeasBundle\Domain\Event\IdeaSupported;
use Phil\IdeasBundle\Domain\Event\SupportWithdrawn;
use Phil\IdeasBundle\Domain\Model\Idea;
use Phil\IdeasBundle\Infrastructure\Defaults\ConfiguredBoardRules;
use Phil\IdeasBundle\Infrastructure\Memory\InMemoryIdeaRepository;
use Phil\IdeasBundle\Infrastructure\Policy\OpenIdeasPolicy;
use Phil\Ranking\Ranker;
use Phil\RoadmapBundle\Application\IdeaStatusSync;
use Phil\RoadmapBundle\Application\Links;
use Phil\RoadmapBundle\Application\Roadmap;
use Phil\RoadmapBundle\Application\RoadmapDesk;
use Phil\RoadmapBundle\Application\RoadmapMaintenance;
use Phil\RoadmapBundle\Application\RoadmapPages;
use Phil\RoadmapBundle\Domain\Enum\Horizon;
use Phil\RoadmapBundle\Domain\Model\RoadmapItem;
use Phil\RoadmapBundle\Infrastructure\Listener\IdeaEventsListener;
use Phil\RoadmapBundle\Infrastructure\Memory\InMemoryRoadmapRepository;
use Phil\RoadmapBundle\Infrastructure\Policy\ConfiguredRoadmapPolicy;
use Symfony\Component\Clock\MockClock;

/**
 * The idea box and the roadmap over memory stores, a mock clock and a dispatcher that hands the events of the ideas to
 * the listener of the roadmap. "ed" edits every roadmap and moderates every idea board; "pm" edits the roadmap of
 * "product" only and moderates no idea; "mod" moderates the ideas and edits no roadmap.
 */
final readonly class World
{
    public InMemoryIdeaRepository $ideaStore;

    public InMemoryRoadmapRepository $store;

    public MockClock $clock;

    public Dispatcher $events;

    public Ideas $ideas;

    public Supports $supports;

    public Statuses $statuses;

    public Merges $merges;

    public RoadmapDesk $desk;

    public Roadmap $roadmap;

    public Links $links;

    public RoadmapPages $pages;

    public RoadmapMaintenance $maintenance;

    public function __construct(bool $sync = false, bool $listening = true, bool $dispatching = true)
    {
        $this->ideaStore = new InMemoryIdeaRepository();
        $this->store = new InMemoryRoadmapRepository();
        $this->clock = new MockClock('2026-12-04 10:00:00 UTC');
        $this->events = new Dispatcher();
        $ideasPolicy = new OpenIdeasPolicy(['ed', 'mod']);
        $box = new IdeaBox($this->ideaStore, $ideasPolicy, new ConfiguredBoardRules(null, null, []), new Ranker());
        $this->ideas = new Ideas($box, $this->clock, $this->events);
        $this->supports = new Supports($box, $this->clock, $this->events);
        $this->statuses = new Statuses($box, $this->clock, $this->events);
        $this->merges = new Merges($box, $this->clock, $this->events);

        $dispatcher = $dispatching ? $this->events : null;
        $this->desk = new RoadmapDesk(
            new DetachingRepository($this->store),
            new ConfiguredRoadmapPolicy(['ed'], ['product' => ['pm']]),
            $this->ideaStore,
            $sync ? new IdeaStatusSync($this->statuses, $ideasPolicy) : null,
        );
        $this->roadmap = new Roadmap($this->desk, $this->clock, $dispatcher);
        $this->links = new Links($this->desk, $this->clock, $dispatcher);
        $this->pages = new RoadmapPages($this->desk);
        $this->maintenance = new RoadmapMaintenance($this->desk, 'ghost');

        if ($listening) {
            $listener = new IdeaEventsListener($this->links);
            $this->events->listen(IdeaSupported::class, static fn (object $event) => $event instanceof IdeaSupported ? $listener->onSupport($event) : null);
            $this->events->listen(SupportWithdrawn::class, static fn (object $event) => $event instanceof SupportWithdrawn ? $listener->onSupport($event) : null);
            $this->events->listen(IdeaMerged::class, static fn (object $event) => $event instanceof IdeaMerged ? $listener->onMerge($event) : null);
            $this->events->listen(IdeaDeleted::class, static fn (object $event) => $event instanceof IdeaDeleted ? $listener->onDelete($event) : null);
        }
    }

    /**
     * Submits an idea, then moves the clock a minute on.
     */
    public function idea(string $board = 'product', string $title = 'A dark theme for the editor', string $author = 'ana'): Idea
    {
        $idea = $this->ideas->submit($author, $board, $title, 'Easier on the eyes at night.');
        $this->clock->modify('+1 minute');

        return $idea;
    }

    /**
     * Supports the idea by each member given.
     */
    public function support(Idea $idea, string ...$members): void
    {
        foreach ($members as $member) {
            $this->supports->support($member, $idea->id());
        }
    }

    /**
     * Plans an item, then moves the clock a minute on.
     */
    public function item(string $title = 'Dark mode', Horizon $horizon = Horizon::Later, string $board = 'product'): RoadmapItem
    {
        $item = $this->roadmap->plan('ed', $board, $title, null, $horizon);
        $this->clock->modify('+1 minute');

        return $item;
    }

    /**
     * The idea as the store holds it now.
     *
     * @phpstan-impure
     */
    public function fresh(Idea $idea): Idea
    {
        return $this->ideaStore->find($idea->id()) ?? throw new LogicException('The idea is gone.');
    }

    /**
     * The item as the store holds it now.
     *
     * @phpstan-impure
     */
    public function freshItem(RoadmapItem $item): RoadmapItem
    {
        return $this->store->find($item->id()) ?? throw new LogicException('The item is gone.');
    }
}
