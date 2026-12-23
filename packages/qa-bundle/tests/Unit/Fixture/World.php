<?php

declare(strict_types=1);

namespace Phil\QaBundle\Tests\Unit\Fixture;

use Phil\QaBundle\Application\Answers;
use Phil\QaBundle\Application\Posts;
use Phil\QaBundle\Application\QaMaintenance;
use Phil\QaBundle\Application\QaPages;
use Phil\QaBundle\Application\Questions;
use Phil\QaBundle\Application\Votes;
use Phil\QaBundle\Infrastructure\Memory\InMemoryQuestionRepository;
use Phil\QaBundle\Integration\UserBlocks\UserBlocksInteractions;
use Phil\Ranking\Ranker;
use Phil\UserBlocks\InMemoryUserBlocksStore;
use Phil\UserBlocks\UserBlocks;
use ReflectionClass;
use Symfony\Component\Clock\MockClock;

/**
 * The services over a memory store, a mock clock, a recording dispatcher, recording recognitions and the blocks of
 * phil/user-blocks in memory.
 */
final readonly class World
{
    public RecordingRepository $repository;

    public MockClock $clock;

    public RecordingDispatcher $events;

    public RecordingRecognitions $recognitions;

    public UserBlocks $blocks;

    public Questions $questions;

    public Answers $answers;

    public Votes $votes;

    public QaPages $pages;

    public QaMaintenance $maintenance;

    public function __construct(bool $oneAnswerPerMember = true, ?int $reminderDays = 7)
    {
        $this->repository = new RecordingRepository(new InMemoryQuestionRepository());
        $this->clock = new MockClock('2026-12-02 10:00:00 UTC');
        $this->events = new RecordingDispatcher();
        $this->recognitions = new RecordingRecognitions();
        $this->blocks = new UserBlocks(new InMemoryUserBlocksStore(), $this->clock);
        $ranker = new Ranker();
        $posts = new Posts($this->repository, new SectionPolicy(), $this->recognitions, $ranker, new UserBlocksInteractions($this->blocks));
        $this->questions = new Questions($posts, $this->clock, $this->events);
        $this->answers = new Answers($posts, $this->clock, $this->events, $oneAnswerPerMember);
        $this->votes = new Votes($posts, $this->clock);
        $this->pages = new QaPages($this->repository, $ranker, $this->clock);
        $this->maintenance = new QaMaintenance($posts, $this->clock, $this->events, $reminderDays, 'ghost');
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
