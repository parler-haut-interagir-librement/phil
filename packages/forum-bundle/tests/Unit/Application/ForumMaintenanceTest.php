<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\ForumBundle\Application\ForumMaintenance;
use Phil\ForumBundle\Domain\Enum\TimerAction;
use Phil\ForumBundle\Domain\Event\ThreadArchived;
use Phil\ForumBundle\Domain\Event\ThreadClosed;
use Phil\ForumBundle\Domain\Event\ThreadOpened;
use Phil\ForumBundle\Domain\Exception\InvalidForum;
use Phil\ForumBundle\Domain\Model\Thread;
use Phil\ForumBundle\Domain\Model\Vote;
use Phil\ForumBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\ForumBundle\Tests\Unit\Fixture\MergedBefore;
use Phil\ForumBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

#[CoversClass(ForumMaintenance::class)]
final class ForumMaintenanceTest extends TestCase
{
    use AssertsThrown;

    private World $world;

    protected function setUp(): void
    {
        $this->world = new World();
    }

    public function testTheTimersFallDueInOrder(): void
    {
        $close = $this->world->thread();
        $open = $this->world->thread();
        $archive = $this->world->thread();
        $unpin = $this->world->thread();
        $later = $this->world->thread();
        $now = $this->world->clock->now();
        $this->world->threads->close($open->id(), 'mod');
        $this->world->threads->pin($unpin->id(), 'mod');
        $this->world->threads->schedule($close->id(), 'mod', TimerAction::Close, $now->modify('+1 hour'));
        $this->world->threads->schedule($open->id(), 'mod', TimerAction::Open, $now->modify('+2 hours'));
        $this->world->threads->schedule($archive->id(), 'mod', TimerAction::Archive, $now->modify('+3 hours'));
        $this->world->threads->schedule($unpin->id(), 'mod', TimerAction::Unpin, $now->modify('+4 hours'));
        $this->world->threads->schedule($later->id(), 'mod', TimerAction::Close, $now->modify('+2 days'));
        $this->world->events->clear();

        self::assertSame(0, $this->world->maintenance->runTimers());
        $this->world->clock->modify('+2 hours');
        self::assertSame(1, $this->world->maintenance->runTimers(1));
        self::assertTrue($this->world->fresh($close)->isClosed());
        self::assertNull($this->world->fresh($close)->timerAction());
        self::assertTrue($this->world->fresh($open)->isClosed());
        self::assertSame(1, $this->world->maintenance->runTimers());
        self::assertFalse($this->world->fresh($open)->isClosed());
        $this->world->clock->modify('+2 hours');
        self::assertSame(2, $this->world->maintenance->runTimers());
        self::assertTrue($this->world->fresh($archive)->isArchived());
        self::assertFalse($this->world->fresh($unpin)->isPinned());
        self::assertNull($this->world->fresh($unpin)->timerAt());
        self::assertSame(TimerAction::Close, $this->world->fresh($later)->timerAction());

        $events = $this->world->events->all();
        self::assertCount(3, $events);
        self::assertInstanceOf(ThreadClosed::class, $events[0]);
        self::assertSame([$close->id(), null], [$events[0]->threadId, $events[0]->by]);
        self::assertInstanceOf(ThreadOpened::class, $events[1]);
        self::assertSame($open->id(), $events[1]->threadId);
        self::assertInstanceOf(ThreadArchived::class, $events[2]);
        self::assertSame([$archive->id(), null], [$events[2]->threadId, $events[2]->by]);
    }

    public function testATimerWithNothingLeftToDoDispatchesNothing(): void
    {
        $closed = $this->world->thread();
        $open = $this->world->thread();
        $now = $this->world->clock->now();
        $this->world->threads->schedule($closed->id(), 'mod', TimerAction::Close, $now->modify('+1 hour'));
        $this->world->threads->schedule($open->id(), 'mod', TimerAction::Open, $now->modify('+1 hour'));
        $this->world->threads->close($closed->id(), 'mod');
        $this->world->events->clear();
        $this->world->clock->modify('+1 hour');

        self::assertSame(2, $this->world->maintenance->runTimers());
        self::assertSame([], $this->world->events->all());
        self::assertTrue($this->world->fresh($closed)->isClosed());
        self::assertFalse($this->world->fresh($open)->isClosed());
    }

    public function testInactiveThreadsAreArchivedByForum(): void
    {
        $this->world->forums->archiveAfter('general', 30);
        $this->world->forums->archiveAfter('course', 7);

        $quiet = $this->world->thread('ana', 'general');
        $busy = $this->world->thread('ana', 'general');
        $week = $this->world->thread('ana', 'course');
        $sub = $this->world->thread('ana', 'course/week-1');
        $this->world->clock->modify('+29 days');
        $this->world->replies->reply($busy->id(), 'bob', 'Still here.');
        $this->world->events->clear();

        self::assertSame(1, $this->world->maintenance->archiveInactive());
        self::assertTrue($this->world->fresh($week)->isArchived());
        self::assertFalse($this->world->fresh($quiet)->isArchived());
        self::assertFalse($this->world->fresh($sub)->isArchived());
        $this->world->clock->modify('+1 day');

        self::assertSame(1, $this->world->maintenance->archiveInactive());
        self::assertTrue($this->world->fresh($quiet)->isArchived());
        self::assertFalse($this->world->fresh($busy)->isArchived());
        self::assertSame(0, $this->world->maintenance->archiveInactive());
        self::assertSame(['ThreadArchived', 'ThreadArchived'], $this->world->eventNames());
    }

    public function testArchivingStopsAtTheLimit(): void
    {
        $this->world->forums->archiveAfter('course', 1);
        $this->world->forums->archiveAfter('general', 1);

        $threads = [$this->world->thread('ana', 'course'), $this->world->thread('ana', 'course'), $this->world->thread('ana', 'general')];
        $this->world->clock->modify('+2 days');

        self::assertSame(1, $this->world->maintenance->archiveInactive(1));
        self::assertSame([true, false, false], array_map(fn (Thread $thread): bool => $this->world->fresh($thread)->isArchived(), $threads));
        self::assertSame(2, $this->world->maintenance->archiveInactive(2));
        self::assertTrue($this->world->fresh($threads[2])->isArchived());
    }

    public function testArchivingWalksEveryForum(): void
    {
        $threads = [];

        for ($i = 0; $i < 105; ++$i) {
            $this->world->forums->create(\sprintf('f%03d', $i), 'Forum '.$i);
            $this->world->forums->archiveAfter(\sprintf('f%03d', $i), 1);
        }

        $threads[] = $this->world->thread('ana', 'f104');
        $this->world->clock->modify('+2 days');

        self::assertSame(1, $this->world->maintenance->archiveInactive());
        self::assertTrue($this->world->fresh($threads[0])->isArchived());
    }

    public function testRefreshingTheKeysStillDecaying(): void
    {
        $thread = $this->world->thread();
        $this->world->votes->vote($thread->id(), 'bob');
        $key = $thread->hotKey();
        $this->world->clock->modify('+1 day');

        self::assertSame(1, $this->world->maintenance->refreshKeys());
        self::assertLessThan($key, $this->world->fresh($thread)->hotKey());
        self::assertSame('2026-12-03 10:01:00', $this->world->fresh($thread)->keyRefreshedAt()->format('Y-m-d H:i:s'));

        $this->world->clock->modify('+1000 days');
        $this->world->maintenance->refreshKeys();
        self::assertSame(0, $this->world->maintenance->refreshKeys());
    }

    public function testForgettingAMember(): void
    {
        $thread = $this->world->thread('gone');
        $other = $this->world->thread('ana');
        $reply = $this->world->replies->reply($other->id(), 'gone', 'Bye.');
        $this->world->votes->vote($other->id(), 'gone');
        $this->world->votes->vote($reply->id(), 'ana');

        $byGone = $this->world->replies->reply($other->id(), 'bob', 'Hi.');
        $this->world->votes->vote($byGone->id(), 'gone');
        $this->world->marks->markRead($other->id(), 'gone');

        $merged = $this->world->thread('ana');
        $this->world->votes->vote($merged->id(), 'gone');
        $this->world->splits->merge($merged->id(), $thread->id(), 'mod');

        self::assertSame(2, $this->world->maintenance->forgetMember('gone'));
        self::assertSame(['ghost', 'ghost'], [$this->world->fresh($thread)->author(), $this->world->freshPost($reply)->author()]);
        self::assertSame(0, $this->world->fresh($other)->upvotes());
        self::assertSame(0, $this->world->freshPost($byGone)->upvotes());
        self::assertSame(1, $this->world->freshPost($reply)->upvotes());
        self::assertSame([], $this->world->repository->votesBy('gone', 10));
        self::assertNull($this->world->repository->readMark($other->id(), 'gone'));
        self::assertSame(0, $this->world->repository->findPost($merged->id())?->upvotes());
        self::assertSame(0, $this->world->maintenance->forgetMember('gone'));
    }

    public function testEachBatchHoldsFiveHundredRowsByDefault(): void
    {
        $this->world->forums->archiveAfter('course', 1);
        $this->world->store->forget();
        $this->world->maintenance->runTimers();
        $this->world->maintenance->archiveInactive();
        $this->world->maintenance->emptyMerged();
        $this->world->maintenance->refreshKeys();

        self::assertSame([500], array_map(static fn (array $arguments): mixed => $arguments[1], $this->world->store->argumentsOf('dueTimers')));
        self::assertSame([[500]], $this->world->store->argumentsOf('staleKeys'));
        self::assertSame([[500]], $this->world->store->argumentsOf('mergedWithText'));
        self::assertSame([null, 100], $this->world->store->argumentsOf('archivingForums')[0]);
        self::assertSame([500], array_map(static fn (array $arguments): mixed => $arguments[2], $this->world->store->argumentsOf('inactive')));
    }

    public function testArchivingAsksForTheRowsLeftToArchive(): void
    {
        $this->world->forums->archiveAfter('course', 1);
        $this->world->forums->archiveAfter('general', 1);
        $this->world->thread('ana', 'course');
        $this->world->thread('ana', 'course');
        $this->world->thread('ana', 'general');
        $this->world->clock->modify('+2 days');
        $this->world->store->forget();

        self::assertSame(3, $this->world->maintenance->archiveInactive(5));
        self::assertSame([['course', 5], ['general', 3]], array_map(static fn (array $arguments): array => [$arguments[0], $arguments[2]], $this->world->store->argumentsOf('inactive')));
        self::assertSame([[null, 100], ['general', 100]], $this->world->store->argumentsOf('archivingForums'));
    }

    public function testArchivingStopsWalkingOnceTheLimitIsReached(): void
    {
        $this->world->forums->archiveAfter('course', 1);
        $this->world->forums->archiveAfter('general', 1);
        $this->world->thread('ana', 'course');
        $this->world->thread('ana', 'general');
        $this->world->clock->modify('+2 days');
        $this->world->store->forget();

        self::assertSame(1, $this->world->maintenance->archiveInactive(1));
        self::assertCount(1, $this->world->store->argumentsOf('inactive'));
        self::assertCount(1, $this->world->store->argumentsOf('archivingForums'));
    }

    public function testArchivingWalksEveryForumWhenTheLimitIsFar(): void
    {
        $this->world->forums->archiveAfter('course', 1);
        $this->world->forums->archiveAfter('general', 1);
        $this->world->thread('ana', 'course');
        $this->world->thread('ana', 'general');
        $this->world->clock->modify('+2 days');
        $this->world->store->forget();

        self::assertSame(2, $this->world->maintenance->archiveInactive(5));
        self::assertCount(2, $this->world->store->argumentsOf('inactive'));
        self::assertCount(2, $this->world->store->argumentsOf('archivingForums'));
    }

    public function testATimerWithoutAnActionIsCleared(): void
    {
        $thread = $this->world->thread();
        $stored = $this->world->repository->find($thread->id());
        self::assertInstanceOf(Thread::class, $stored);
        new ReflectionProperty(Thread::class, 'timerAt')->setValue($stored, $this->world->clock->now()->modify('-1 minute'));
        $this->world->events->clear();

        self::assertSame(1, $this->world->maintenance->runTimers());
        self::assertNull($this->world->fresh($thread)->timerAt());
        self::assertSame([], $this->world->events->all());
    }

    public function testForgettingVotesWhoseSubjectsAreGone(): void
    {
        $now = $this->world->clock->now();
        $this->world->repository->saveVote(new Vote('01JKP00000000000000000000A', '01JKT00000000000000000000Z', 'gone', $now));

        self::assertSame(0, $this->world->maintenance->forgetMember('gone'));
        self::assertSame([], $this->world->repository->votesBy('gone', 10));
    }

    public function testForgettingAVoteOnAMergedThreadLeavesThatThreadAlone(): void
    {
        $into = $this->world->thread('ana');
        $from = $this->world->thread('bob');
        $this->world->splits->merge($from->id(), $into->id(), 'mod');
        $this->world->repository->saveVote(new Vote($from->id(), $from->id(), 'gone', $this->world->clock->now()));
        $this->world->store->forget();

        $this->world->maintenance->forgetMember('gone');

        self::assertNotContains($from->id(), array_map(static fn (Thread $saved): string => $saved->id(), $this->world->store->savedThreads()));
    }

    public function testTheThreadsMergedBeforeAreEmptied(): void
    {
        $into = $this->world->thread('ana', 'general', 'The original');
        $older = MergedBefore::of($this->world->thread('ana'), $into->id(), 'Former title', 'https://example.org/', 'Former text.');
        $newer = MergedBefore::of($this->world->thread('ana'), $into->id(), body: 'Former text.');
        $this->world->repository->save($older);
        $this->world->repository->save($newer);

        self::assertSame(1, $this->world->maintenance->emptyMerged(1));
        self::assertSame(['', null, null, $into->id()], [$this->world->fresh($older)->title(), $this->world->fresh($older)->link(), $this->world->fresh($older)->body(), $this->world->fresh($older)->mergedInto()]);
        self::assertSame('Former text.', $this->world->fresh($newer)->body());
        self::assertSame(1, $this->world->maintenance->emptyMerged());
        self::assertSame(0, $this->world->maintenance->emptyMerged());
        self::assertSame('The original', $this->world->fresh($into)->title());
    }

    public function testTheExportLeavesOutWhatRemainsOfAMergedThread(): void
    {
        $into = $this->world->thread('bob');
        $merged = $this->world->thread('ana');
        $this->world->splits->merge($merged->id(), $into->id(), 'mod');
        $before = MergedBefore::of($this->world->thread('ana'), $into->id(), 'Former title');
        $this->world->repository->save($before);
        $live = $this->world->thread('ana');

        $export = $this->world->maintenance->exportMember('ana');

        self::assertSame([$before->id(), $live->id()], array_column($export['threads'], 'id'));
        self::assertSame([$merged->id()], array_column($export['replies'], 'id'));
    }

    public function testTheBounds(): void
    {
        self::assertThrown(InvalidForum::class, 'A batch handles 1 to 1000 rows.', fn (): int => $this->world->maintenance->emptyMerged(0));
        self::assertThrown(InvalidForum::class, 'A batch handles 1 to 1000 rows.', fn (): int => $this->world->maintenance->runTimers(0));
        self::assertThrown(InvalidForum::class, 'A batch handles 1 to 1000 rows.', fn (): int => $this->world->maintenance->archiveInactive(1001));
        self::assertThrown(InvalidForum::class, 'A batch handles 1 to 1000 rows.', fn (): int => $this->world->maintenance->refreshKeys(1001));
        self::assertSame(0, $this->world->maintenance->refreshKeys(1000));
        self::assertSame(0, $this->world->maintenance->runTimers(1));
        self::assertThrown(InvalidForum::class, 'never an email address', fn (): ForumMaintenance => new ForumMaintenance($this->world->board, $this->world->clock, null, 'a@b'));
        self::assertSame(ForumMaintenance::STAND_IN, 'deleted-member');
    }

    public function testTheDefaultStandIn(): void
    {
        $maintenance = new ForumMaintenance($this->world->board, $this->world->clock);
        $thread = $this->world->thread('gone');
        $maintenance->forgetMember('gone');

        self::assertSame('deleted-member', $this->world->fresh($thread)->author());
        self::assertInstanceOf(DateTimeImmutable::class, $this->world->fresh($thread)->createdAt());
    }
}
