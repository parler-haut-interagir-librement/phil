<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Tests\Unit\Fixture;

use LogicException;
use Phil\ForumBundle\Application\Board;
use Phil\ForumBundle\Application\ForumMaintenance;
use Phil\ForumBundle\Application\ForumPages;
use Phil\ForumBundle\Application\Forums;
use Phil\ForumBundle\Application\PostingRules;
use Phil\ForumBundle\Application\ReadMarks;
use Phil\ForumBundle\Application\Replies;
use Phil\ForumBundle\Application\Splits;
use Phil\ForumBundle\Application\Threads;
use Phil\ForumBundle\Application\Votes;
use Phil\ForumBundle\Domain\Model\Post;
use Phil\ForumBundle\Domain\Model\Thread;
use Phil\ForumBundle\Infrastructure\Memory\InMemoryForumRepository;
use Phil\Ranking\Ranker;
use ReflectionClass;
use Symfony\Component\Clock\MockClock;

/**
 * The services over a memory store that keeps copies, a record of its calls, a mock clock, a recording dispatcher, the test policy, the new accounts whose
 * name starts with "new" and a member who takes no replies. Three forums: "general", "course" and "course/week-1"
 * under it, and "staff".
 */
final readonly class World
{
    public InMemoryForumRepository $repository;

    public DetachedRepository $store;

    public MockClock $clock;

    public RecordingDispatcher $events;

    public Policy $policy;

    public Board $board;

    public PostingRules $rules;

    public Forums $forums;

    public Threads $threads;

    public Replies $replies;

    public Votes $votes;

    public Splits $splits;

    public ReadMarks $marks;

    public ForumPages $pages;

    public ForumMaintenance $maintenance;

    public function __construct(int $threadsPerDay = 3, int $repliesPerDay = 20, bool $links = false, bool $dispatching = true)
    {
        $this->repository = new InMemoryForumRepository();
        $this->store = new DetachedRepository($this->repository);
        $this->clock = new MockClock('2026-12-02 10:00:00 UTC');
        $this->events = new RecordingDispatcher();
        $dispatcher = $dispatching ? $this->events : null;
        $this->policy = new Policy();
        $ranker = new Ranker();
        $this->board = new Board($this->store, $this->policy, $ranker);
        $this->rules = new PostingRules($this->store, new Newcomers(), new Blocks(), $threadsPerDay, $repliesPerDay, $links);
        $this->forums = new Forums($this->board);
        $this->threads = new Threads($this->board, $this->rules, $this->clock, $dispatcher);
        $this->replies = new Replies($this->board, $this->rules, $this->clock, $dispatcher);
        $this->votes = new Votes($this->board, $this->clock);
        $this->splits = new Splits($this->board, $this->clock, $dispatcher);
        $this->marks = new ReadMarks($this->board, $this->clock);
        $this->pages = new ForumPages($this->board, $ranker, $this->clock);
        $this->maintenance = new ForumMaintenance($this->board, $this->clock, $dispatcher, 'ghost');

        $this->forums->create('general', 'General');
        $this->forums->create('course', 'Course');
        $this->forums->create('course/week-1', 'Week 1', 'course');
        $this->forums->create('staff', 'Staff');
        $this->forums->offerTags('general', ['help', 'news', 'off-topic']);
    }

    /**
     * Starts a thread holding a text, then moves the clock a minute on.
     */
    public function thread(string $author = 'ana', string $forum = 'general', string $title = 'A thread', ?string $link = null): Thread
    {
        $thread = $this->threads->start($author, $forum, $title, $link, null === $link ? 'Its text.' : null);
        $this->clock->modify('+1 minute');

        return $thread;
    }

    /**
     * The thread as the store holds it now: a thread the services changed is read again to see the change.
     *
     * @phpstan-impure
     */
    public function fresh(Thread $thread): Thread
    {
        return $this->repository->find($thread->id()) ?? throw new LogicException('The thread is gone.');
    }

    /**
     * The reply as the store holds it now.
     *
     * @phpstan-impure
     */
    public function freshPost(Post $post): Post
    {
        return $this->repository->findPost($post->id()) ?? throw new LogicException('The reply is gone.');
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
