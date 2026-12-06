<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Tests\Unit\Application;

use Phil\ForumBundle\Application\ForumMaintenance;
use Phil\ForumBundle\Application\Replies;
use Phil\ForumBundle\Application\Splits;
use Phil\ForumBundle\Application\Threads;
use Phil\ForumBundle\Domain\Enum\TimerAction;
use Phil\ForumBundle\Domain\Enum\Visibility;
use Phil\ForumBundle\Domain\Model\Post;
use Phil\ForumBundle\Domain\Model\Thread;
use Phil\ForumBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The events are optional: every service does its work when the application has no dispatcher.
 */
#[CoversClass(Threads::class)]
#[CoversClass(Replies::class)]
#[CoversClass(Splits::class)]
#[CoversClass(ForumMaintenance::class)]
final class NoDispatcherTest extends TestCase
{
    private World $world;

    protected function setUp(): void
    {
        $this->world = new World(dispatching: false);
    }

    public function testThreadsChangeWithoutAnEvent(): void
    {
        $thread = $this->world->thread();
        $this->world->threads->close($thread->id(), 'mod');
        $this->world->threads->open($thread->id(), 'mod');
        $this->world->threads->show($thread->id(), 'mod', Visibility::Hidden);
        $this->world->threads->move($thread->id(), 'mod', 'course');
        $this->world->threads->archive($thread->id(), 'mod');

        $erased = $this->world->thread();
        $this->world->threads->delete($erased->id(), 'ana');

        self::assertTrue($this->world->fresh($thread)->isArchived());
        self::assertNotInstanceOf(Thread::class, $this->world->repository->find($erased->id()));
    }

    public function testRepliesChangeWithoutAnEvent(): void
    {
        $thread = $this->world->thread();
        $reply = $this->world->replies->reply($thread->id(), 'bob', 'A reply.');
        $this->world->replies->show($reply->id(), 'mod', Visibility::Hidden);
        $this->world->replies->delete($reply->id(), 'bob');

        self::assertNotInstanceOf(Post::class, $this->world->repository->findPost($reply->id()));
    }

    public function testMergingAndSplittingWithoutAnEvent(): void
    {
        $into = $this->world->thread();
        $from = $this->world->thread();
        $this->world->splits->merge($from->id(), $into->id(), 'mod');
        $reply = $this->world->replies->reply($into->id(), 'bob', 'Aside.');
        $split = $this->world->splits->split($into->id(), [$reply->id()], 'An aside', 'mod');

        self::assertSame($reply->id(), $split->id());
        self::assertSame($into->id(), $this->world->fresh($from)->mergedInto());
    }

    public function testTheMaintenanceWithoutAnEvent(): void
    {
        $this->world->forums->archiveAfter('course', 1);
        $timed = $this->world->thread();
        $quiet = $this->world->thread('ana', 'course');
        $this->world->threads->schedule($timed->id(), 'mod', TimerAction::Close, $this->world->clock->now()->modify('+1 hour'));
        $this->world->clock->modify('+2 days');

        self::assertSame(1, $this->world->maintenance->runTimers());
        self::assertSame(1, $this->world->maintenance->archiveInactive());
        self::assertTrue($this->world->fresh($timed)->isClosed());
        self::assertTrue($this->world->fresh($quiet)->isArchived());
    }
}
