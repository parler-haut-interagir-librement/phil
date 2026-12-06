<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Tests\Unit\Fixture;

use LogicException;
use Phil\IdeasBundle\Application\Consultations;
use Phil\IdeasBundle\Application\IdeaBox;
use Phil\IdeasBundle\Application\IdeaPages;
use Phil\IdeasBundle\Application\Ideas;
use Phil\IdeasBundle\Application\IdeasMaintenance;
use Phil\IdeasBundle\Application\Merges;
use Phil\IdeasBundle\Application\Statuses;
use Phil\IdeasBundle\Application\Supports;
use Phil\IdeasBundle\Domain\Model\Consultation;
use Phil\IdeasBundle\Domain\Model\Idea;
use Phil\IdeasBundle\Infrastructure\Defaults\ConfiguredBoardRules;
use Phil\IdeasBundle\Infrastructure\Memory\InMemoryIdeaRepository;
use Phil\Ranking\Ranker;
use ReflectionClass;
use Symfony\Component\Clock\MockClock;

/**
 * The services over a memory store that keeps copies, a mock clock, a recording dispatcher, the test policy and polls
 * kept in memory. The board "product" has the budget and the threshold given; the others have neither.
 */
final readonly class World
{
    public InMemoryIdeaRepository $repository;

    public DetachingRepository $store;

    public MockClock $clock;

    public RecordingDispatcher $events;

    public FakePolls $polls;

    public IdeaBox $box;

    public Ideas $ideas;

    public Supports $supports;

    public Statuses $statuses;

    public Merges $merges;

    public IdeaPages $pages;

    public Consultations $consultations;

    public IdeasMaintenance $maintenance;

    public function __construct(?int $budget = null, ?int $threshold = null, bool $dispatching = true)
    {
        $this->repository = new InMemoryIdeaRepository();
        $this->store = new DetachingRepository($this->repository);
        $this->clock = new MockClock('2026-12-03 10:00:00 UTC');
        $this->events = new RecordingDispatcher();
        $this->polls = new FakePolls();
        $dispatcher = $dispatching ? $this->events : null;
        $this->box = new IdeaBox($this->store, new Policy(), new ConfiguredBoardRules(null, null, ['product' => ['support_budget' => $budget, 'response_threshold' => $threshold]]), new Ranker());
        $this->ideas = new Ideas($this->box, $this->clock, $dispatcher);
        $this->supports = new Supports($this->box, $this->clock, $dispatcher);
        $this->statuses = new Statuses($this->box, $this->clock, $dispatcher);
        $this->merges = new Merges($this->box, $this->clock, $dispatcher);
        $this->pages = new IdeaPages($this->box);
        $this->consultations = new Consultations($this->box, $this->polls, $this->clock, $dispatcher);
        $this->maintenance = new IdeasMaintenance($this->box, $this->clock, $dispatcher, 'ghost');
    }

    /**
     * Submits an idea, then moves the clock a minute on.
     */
    public function idea(string $author = 'ana', string $board = 'product', string $title = 'A dark theme for the editor'): Idea
    {
        $idea = $this->ideas->submit($author, $board, $title, 'Easier on the eyes at night.');
        $this->clock->modify('+1 minute');

        return $idea;
    }

    /**
     * The idea as the store holds it now.
     *
     * @phpstan-impure
     */
    public function fresh(Idea $idea): Idea
    {
        return $this->repository->find($idea->id()) ?? throw new LogicException('The idea is gone.');
    }

    /**
     * Whether the member's support of the idea is active, as the store holds it now; null when there is none.
     *
     * @phpstan-impure
     */
    public function active(Idea $idea, string $member): ?bool
    {
        return $this->repository->support($idea->id(), $member)?->isActive();
    }

    /**
     * The consultation as the store holds it now.
     *
     * @phpstan-impure
     */
    public function freshConsultation(Consultation $consultation): Consultation
    {
        return $this->repository->findConsultation($consultation->id()) ?? throw new LogicException('The consultation is gone.');
    }

    /**
     * The class names of the events dispatched, without their namespace, then forgets them.
     *
     * @return list<string>
     */
    public function eventNames(): array
    {
        $names = array_map(static fn (object $event): string => new ReflectionClass($event)->getShortName(), $this->events->all());
        $this->events->clear();

        return $names;
    }
}
