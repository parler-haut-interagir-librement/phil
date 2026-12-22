<?php

declare(strict_types=1);

namespace Phil\CommentsBundle\Tests\Unit\Infrastructure\UserBlocks;

use Phil\CommentsBundle\Application\AllInteractions;
use Phil\CommentsBundle\Application\Comments;
use Phil\CommentsBundle\Application\Exception\CommentRefused;
use Phil\CommentsBundle\Infrastructure\Memory\InMemoryCommentRepository;
use Phil\CommentsBundle\Infrastructure\Memory\InMemoryThreadRepository;
use Phil\CommentsBundle\Infrastructure\UserBlocks\UserBlocksInteractions;
use Phil\Resource\ResourceReference;
use Phil\UserBlocks\InMemoryUserBlocksStore;
use Phil\UserBlocks\UserBlocks;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(UserBlocksInteractions::class)]
#[CoversClass(AllInteractions::class)]
#[CoversClass(Comments::class)]
final class UserBlocksInteractionsTest extends TestCase
{
    private UserBlocks $blocks;

    private Comments $comments;

    protected function setUp(): void
    {
        $clock = new MockClock('2026-12-22 10:00:00 UTC');
        $this->blocks = new UserBlocks(new InMemoryUserBlocksStore(), $clock);
        $this->comments = new Comments(new InMemoryThreadRepository(), new InMemoryCommentRepository(), $clock, interactions: new UserBlocksInteractions($this->blocks));
    }

    public function testABlockedMemberDoesNotReplyInTheThreadOfTheMemberWhoBlocksThem(): void
    {
        $thread = $this->comments->openOnPage($this->page(), $this->member('ada'), 'Hi')->thread->id;
        $this->blocks->block('ada', 'bob');

        $this->expectExceptionObject(CommentRefused::because('reply in this thread'));

        $this->comments->reply($thread, $this->member('bob'), 'Hello');
    }

    public function testAMemberDoesNotReplyInTheThreadOfAMemberTheyBlock(): void
    {
        $thread = $this->comments->openOnPage($this->page(), $this->member('ada'), 'Hi')->thread->id;
        $this->blocks->block('bob', 'ada');

        $this->expectExceptionObject(CommentRefused::because('reply in this thread'));

        $this->comments->reply($thread, $this->member('bob'), 'Hello');
    }

    public function testAMuteOrAnIgnoreLetsTheReplyThroughAndAuthorsAnswerTheirOwnThread(): void
    {
        $thread = $this->comments->openOnPage($this->page(), $this->member('ada'), 'Hi')->thread->id;
        $this->blocks->ignore('ada', 'bob');

        $this->blocks->mute('bob', 'ada');

        self::assertCount(2, $this->comments->reply($thread, $this->member('bob'), 'Hello')->comments);
        self::assertCount(3, $this->comments->reply($thread, $this->member('ada'), 'Still here')->comments);
    }

    public function testWithoutBlocksEveryReplyIsAllowed(): void
    {
        self::assertTrue(new AllInteractions()->mayReply($this->member('bob'), $this->member('ada')));
    }

    private function page(): ResourceReference
    {
        return ResourceReference::of('page', '1');
    }

    private function member(string $id): ResourceReference
    {
        return ResourceReference::of('user', $id);
    }
}
