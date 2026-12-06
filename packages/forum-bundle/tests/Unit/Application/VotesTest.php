<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Tests\Unit\Application;

use Phil\ForumBundle\Application\Votes;
use Phil\ForumBundle\Domain\Enum\Visibility;
use Phil\ForumBundle\Domain\Exception\ActionNotAllowed;
use Phil\ForumBundle\Domain\Exception\InvalidForum;
use Phil\ForumBundle\Domain\Exception\ThreadNotFound;
use Phil\ForumBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\ForumBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Votes::class)]
final class VotesTest extends TestCase
{
    use AssertsThrown;

    private World $world;

    protected function setUp(): void
    {
        $this->world = new World();
    }

    public function testVotingForAThreadRaisesItsKey(): void
    {
        $thread = $this->world->thread();
        $before = $thread->hotKey();

        self::assertSame(1, $this->world->votes->vote($thread->id(), 'bob'));
        self::assertSame(1, $this->world->votes->vote($thread->id(), 'bob'));
        self::assertSame(2, $this->world->votes->vote($thread->id(), 'cy'));
        self::assertSame(2, $this->world->fresh($thread)->upvotes());
        self::assertGreaterThan($before, $this->world->fresh($thread)->hotKey());
        self::assertSame(1, $this->world->votes->unvote($thread->id(), 'bob'));
        self::assertSame(1, $this->world->votes->unvote($thread->id(), 'bob'));
        self::assertSame(1, $this->world->fresh($thread)->upvotes());
    }

    public function testVotingForAReply(): void
    {
        $thread = $this->world->thread();
        $reply = $this->world->replies->reply($thread->id(), 'bob', 'Good point.');

        self::assertSame(1, $this->world->votes->vote($reply->id(), 'ana'));
        self::assertSame(1, $this->world->freshPost($reply)->upvotes());
        self::assertSame(0, $this->world->fresh($thread)->upvotes());
        $vote = $this->world->repository->vote($reply->id(), 'ana');
        self::assertNotNull($vote);
        self::assertSame($thread->id(), $vote->threadId());
        self::assertSame('2026-12-02 10:01:00', $vote->createdAt()->format('Y-m-d H:i:s'));
        self::assertSame(0, $this->world->votes->unvote($reply->id(), 'ana'));
        self::assertSame(0, $this->world->freshPost($reply)->upvotes());
    }

    public function testNeverForOnesOwnPost(): void
    {
        $thread = $this->world->thread();
        $reply = $this->world->replies->reply($thread->id(), 'bob', 'Mine.');

        self::assertThrown(ActionNotAllowed::class, 'votes for the posts of others', fn (): int => $this->world->votes->vote($thread->id(), 'ana'));
        self::assertThrown(ActionNotAllowed::class, 'votes for the posts of others', fn (): int => $this->world->votes->vote($reply->id(), 'bob'));
        self::assertSame(1, $this->world->votes->vote($reply->id(), 'ana'));
    }

    public function testThePolicyHiddenPostsAndArchivedThreads(): void
    {
        $thread = $this->world->thread();
        $reply = $this->world->replies->reply($thread->id(), 'bob', 'Hidden soon.');

        self::assertThrown(ActionNotAllowed::class, 'You only read.', fn (): int => $this->world->votes->vote($thread->id(), 'quiet'));
        $this->world->replies->show($reply->id(), 'mod', Visibility::Hidden);
        self::assertThrown(ActionNotAllowed::class, 'A hidden post takes no votes.', fn (): int => $this->world->votes->vote($reply->id(), 'ana'));
        $this->world->threads->show($thread->id(), 'mod', Visibility::Hidden);
        self::assertThrown(ActionNotAllowed::class, 'A hidden post takes no votes.', fn (): int => $this->world->votes->vote($thread->id(), 'cy'));
        $this->world->threads->archive($thread->id(), 'mod');
        self::assertThrown(ActionNotAllowed::class, 'The thread is archived.', fn (): int => $this->world->votes->vote($thread->id(), 'cy'));
        self::assertThrown(ThreadNotFound::class, 'No thread', fn (): int => $this->world->votes->vote('01JKQ00000000000000000000Z', 'cy'));
        self::assertThrown(InvalidForum::class, 'post identifier', fn (): int => $this->world->votes->vote('nope', 'cy'));
    }
}
