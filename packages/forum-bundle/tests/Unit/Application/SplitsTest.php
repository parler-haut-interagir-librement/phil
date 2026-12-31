<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Tests\Unit\Application;

use Phil\ForumBundle\Application\Splits;
use Phil\ForumBundle\Domain\Enum\Visibility;
use Phil\ForumBundle\Domain\Event\ThreadsMerged;
use Phil\ForumBundle\Domain\Event\ThreadSplit;
use Phil\ForumBundle\Domain\Exception\ActionNotAllowed;
use Phil\ForumBundle\Domain\Exception\ModerationRefused;
use Phil\ForumBundle\Domain\Model\Post;
use Phil\ForumBundle\Domain\Model\Thread;
use Phil\ForumBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\ForumBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Splits::class)]
final class SplitsTest extends TestCase
{
    use AssertsThrown;

    private World $world;

    protected function setUp(): void
    {
        $this->world = new World();
    }

    public function testMergingMovesRepliesAndVotesAndKeepsAPointer(): void
    {
        $from = $this->world->thread('ana', 'general', 'The duplicate', 'https://example.org/');
        $into = $this->world->thread('bob', 'course', 'The original');
        $reply = $this->world->replies->reply($from->id(), 'cy', 'A reply.');
        $this->world->votes->vote($from->id(), 'cy');
        $this->world->votes->vote($reply->id(), 'ana');

        $older = $this->world->thread('dee');
        $this->world->splits->merge($older->id(), $from->id(), 'mod');
        $this->world->events->clear();

        self::assertSame($into->id(), $this->world->splits->merge($from->id(), $into->id(), 'mod')->id());

        $opening = $this->world->repository->findPost($from->id());
        self::assertInstanceOf(Post::class, $opening);
        self::assertSame([$into->id(), 'ana', 'https://example.org/', null, 1], [$opening->threadId(), $opening->author(), $opening->body(), $opening->parentId(), $opening->upvotes()]);
        self::assertEquals($from->createdAt(), $opening->createdAt());
        self::assertSame($into->id(), $this->world->freshPost($reply)->threadId());
        self::assertSame($into->id(), $this->world->repository->vote($from->id(), 'cy')?->threadId());
        self::assertSame($into->id(), $this->world->repository->vote($reply->id(), 'ana')?->threadId());
        self::assertSame($into->id(), $this->world->fresh($from)->mergedInto());
        self::assertSame($into->id(), $this->world->fresh($older)->mergedInto());
        self::assertSame(3, $this->world->fresh($into)->replyCount());
        self::assertSame(0, $this->world->fresh($from)->replyCount());
        self::assertSame(0, $this->world->fresh($into)->upvotes());

        $event = $this->world->events->all()[0];
        self::assertInstanceOf(ThreadsMerged::class, $event);
        self::assertSame([$from->id(), $into->id(), 'mod'], [$event->threadId, $event->intoThreadId, $event->by]);

        $page = $this->world->pages->page($from->id());
        self::assertSame($into->id(), $page->thread->id());
        self::assertTrue($page->redirected);
    }

    public function testAMergedOpeningKeepsBothItsLinkAndTextAndItsVisibility(): void
    {
        $from = $this->world->threads->start('ana', 'general', 'Both', 'https://example.org/', 'And text.');
        $into = $this->world->thread('bob');
        $this->world->threads->show($from->id(), 'mod', Visibility::Hidden);
        $this->world->splits->merge($from->id(), $into->id(), 'mod');

        $opening = $this->world->repository->findPost($from->id());
        self::assertSame("https://example.org/\n\nAnd text.", $opening?->body());
        self::assertTrue($opening->isHidden());
        self::assertSame(0, $into->replyCount());
    }

    public function testAMergedThreadKeepsNeitherTitleNorLinkNorText(): void
    {
        $from = $this->world->threads->start('ana', 'general', 'Private title', 'https://example.org/', 'Private text.');
        $into = $this->world->thread('bob');
        $this->world->splits->merge($from->id(), $into->id(), 'mod');
        $this->world->replies->delete($from->id(), 'ana');

        $merged = $this->world->fresh($from);
        self::assertSame(['', null, null], [$merged->title(), $merged->link(), $merged->body()]);
        self::assertSame($into->id(), $this->world->pages->page($from->id())->thread->id());
    }

    public function testMergingNeedsTwoThreadsAndAModeratorOfBoth(): void
    {
        $general = $this->world->thread();
        $week = $this->world->thread('bob', 'course/week-1');

        self::assertThrown(ModerationRefused::class, 'A thread merges into another.', fn (): Thread => $this->world->splits->merge($general->id(), $general->id(), 'mod'));
        self::assertThrown(ActionNotAllowed::class, 'Only a moderator merges a thread.', fn (): Thread => $this->world->splits->merge($general->id(), $week->id(), 'tutor'));
        self::assertThrown(ActionNotAllowed::class, 'Only a moderator merges a thread.', fn (): Thread => $this->world->splits->merge($week->id(), $general->id(), 'tutor'));
        self::assertNull($general->mergedInto());
        self::assertNull($week->mergedInto());
    }

    public function testSplittingOpensANewThreadWithTheEarliestReply(): void
    {
        $from = $this->world->thread();
        $kept = $this->world->replies->reply($from->id(), 'bob', 'On topic.');
        $this->world->clock->modify('+1 minute');
        $first = $this->world->replies->reply($from->id(), 'cy', 'Off topic.');
        $this->world->clock->modify('+1 minute');
        $second = $this->world->replies->reply($from->id(), 'dee', 'Me too.', $first->id());
        $this->world->votes->vote($first->id(), 'ana');
        $this->world->votes->vote($second->id(), 'ana');
        $this->world->events->clear();

        $thread = $this->world->splits->split($from->id(), [$second->id(), $first->id(), $second->id()], 'An aside', 'mod', 'course');

        self::assertSame([$first->id(), 'course', 'cy', 'An aside', 'Off topic.', null], [$thread->id(), $thread->forum(), $thread->author(), $thread->title(), $thread->body(), $thread->link()]);
        self::assertEquals($first->createdAt(), $thread->createdAt());
        self::assertNull($this->world->repository->findPost($first->id()));
        self::assertSame($thread->id(), $this->world->freshPost($second)->threadId());
        self::assertSame($first->id(), $this->world->freshPost($second)->parentId());
        self::assertSame(1, $this->world->fresh($thread)->upvotes());
        self::assertSame(1, $this->world->fresh($thread)->replyCount());
        self::assertSame($thread->id(), $this->world->repository->vote($first->id(), 'ana')?->threadId());
        self::assertSame($thread->id(), $this->world->repository->vote($second->id(), 'ana')?->threadId());
        self::assertSame(1, $this->world->fresh($from)->replyCount());
        self::assertSame($from->id(), $this->world->freshPost($kept)->threadId());

        $event = $this->world->events->all()[0];
        self::assertInstanceOf(ThreadSplit::class, $event);
        self::assertSame([$from->id(), $thread->id(), 'mod'], [$event->threadId, $event->newThreadId, $event->by]);
        self::assertSame(1, $this->world->votes->unvote($second->id(), 'nobody'));
    }

    public function testTheNewThreadIsSavedWithItsVotesBeforeTheVotesMove(): void
    {
        $from = $this->world->thread();
        $first = $this->world->replies->reply($from->id(), 'bob', 'Off topic.');
        $this->world->votes->vote($first->id(), 'cy');
        $this->world->store->forget();

        $thread = $this->world->splits->split($from->id(), [$first->id()], 'An aside', 'mod');

        $names = $this->world->store->names();
        $saves = array_values(array_filter($this->world->store->savedThreads(), static fn (Thread $saved): bool => $saved->id() === $thread->id()));
        self::assertLessThan((int) array_search('moveVotes', $names, true), (int) array_search('save', $names, true));
        self::assertSame(1, $saves[0]->upvotes());
    }

    public function testTheEarliestReplyOpensTheThreadWhateverTheOrderGiven(): void
    {
        $from = $this->world->thread();
        $now = $this->world->clock->now();
        $rows = [['01JKP00000000000000000000D', 0], ['01JKP00000000000000000000A', 2], ['01JKP00000000000000000000C', 1], ['01JKP00000000000000000000B', 1]];

        foreach ($rows as [$id, $minutes]) {
            $this->world->repository->savePost(new Post($id, $from->id(), 'bob', 'Reply '.$id, null, $now->modify('+'.$minutes.' minutes')));
        }

        $thread = $this->world->splits->split($from->id(), ['01JKP00000000000000000000A', '01JKP00000000000000000000B', '01JKP00000000000000000000C', '01JKP00000000000000000000D'], 'An aside', 'mod');

        self::assertSame('01JKP00000000000000000000D', $thread->id());
        self::assertSame($thread->id(), $this->world->freshPost(new Post('01JKP00000000000000000000A', $from->id(), 'bob', 'x', null, $now))->threadId());

        $second = $this->world->splits->split($thread->id(), ['01JKP00000000000000000000B', '01JKP00000000000000000000C', '01JKP00000000000000000000A'], 'Another', 'mod');

        self::assertSame('01JKP00000000000000000000B', $second->id());
    }

    public function testSplittingStaysInTheForumByDefaultAndKeepsTheVisibility(): void
    {
        $from = $this->world->thread();
        $reply = $this->world->replies->reply($from->id(), 'bob', 'Hidden.');
        $this->world->replies->show($reply->id(), 'mod', Visibility::Hidden);

        $thread = $this->world->splits->split($from->id(), [$reply->id()], 'Hidden aside', 'mod');

        self::assertSame('general', $thread->forum());
        self::assertTrue($thread->isHidden());
    }

    public function testSplittingRules(): void
    {
        $from = $this->world->thread('ana', 'course/week-1');
        $other = $this->world->thread();
        $elsewhere = $this->world->replies->reply($other->id(), 'bob', 'Elsewhere.');
        $reply = $this->world->replies->reply($from->id(), 'bob', 'Here.');

        self::assertThrown(ModerationRefused::class, 'A split moves 1 to 100 replies.', fn (): Thread => $this->world->splits->split($from->id(), [], 'Nothing', 'mod'));
        self::assertThrown(ModerationRefused::class, 'A split moves 1 to 100 replies.', fn (): Thread => $this->world->splits->split($from->id(), array_map(static fn (int $i): string => \sprintf('01JKP%021d', $i), range(1, 101)), 'Too many', 'mod'));
        self::assertThrown(ModerationRefused::class, 'replies of its own thread', fn (): Thread => $this->world->splits->split($from->id(), [$elsewhere->id()], 'Wrong', 'mod'));
        self::assertThrown(ActionNotAllowed::class, 'Only a moderator splits a thread.', fn (): Thread => $this->world->splits->split($from->id(), [$reply->id()], 'To general', 'tutor', 'general'));
        self::assertThrown(ActionNotAllowed::class, 'Only a moderator splits a thread.', fn (): Thread => $this->world->splits->split($other->id(), [$elsewhere->id()], 'To course', 'tutor', 'course'));
        self::assertSame('course', $this->world->splits->split($from->id(), [$reply->id()], 'Up a level', 'tutor', 'course')->forum());
    }

    public function testAReplyThatOpenedAThreadIsNotSplitAgain(): void
    {
        $from = $this->world->thread();
        $into = $this->world->thread();
        $this->world->splits->merge($from->id(), $into->id(), 'mod');

        self::assertThrown(ModerationRefused::class, 'opened a thread already', fn (): Thread => $this->world->splits->split($into->id(), [$from->id()], 'Back out', 'mod'));
    }

    public function testOneHundredRepliesSplit(): void
    {
        $from = $this->world->thread();
        $ids = [];

        for ($i = 0; $i < Splits::MAX_SPLIT; ++$i) {
            $ids[] = $this->world->replies->reply($from->id(), 'bob', 'Reply '.$i)->id();
        }

        self::assertSame(99, $this->world->splits->split($from->id(), [...$ids, $ids[0]], 'All of them', 'mod')->replyCount());
    }
}
