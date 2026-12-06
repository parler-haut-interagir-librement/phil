<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Tests\Unit\Application;

use Phil\ForumBundle\Application\PostingRules;
use Phil\ForumBundle\Application\Replies;
use Phil\ForumBundle\Domain\Enum\Visibility;
use Phil\ForumBundle\Domain\Event\PostDeleted;
use Phil\ForumBundle\Domain\Event\ReplyPosted;
use Phil\ForumBundle\Domain\Event\VisibilityChanged;
use Phil\ForumBundle\Domain\Exception\ActionNotAllowed;
use Phil\ForumBundle\Domain\Exception\PostingRefused;
use Phil\ForumBundle\Domain\Exception\PostNotFound;
use Phil\ForumBundle\Domain\Model\Post;
use Phil\ForumBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\ForumBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Replies::class)]
#[CoversClass(PostingRules::class)]
final class RepliesTest extends TestCase
{
    use AssertsThrown;

    private World $world;

    protected function setUp(): void
    {
        $this->world = new World();
    }

    public function testARepliesCountsAndDispatches(): void
    {
        $thread = $this->world->thread();
        $this->world->events->clear();
        $first = $this->world->replies->reply($thread->id(), 'bob', "  First.\r\n  ");
        $this->world->clock->modify('+1 minute');
        $second = $this->world->replies->reply($thread->id(), 'cy', 'Second.', $first->id());

        self::assertSame('First.', $first->body());
        self::assertNull($first->parentId());
        self::assertSame($first->id(), $second->parentId());
        self::assertSame(2, $this->world->fresh($thread)->replyCount());
        self::assertSame('2026-12-02 10:02:00', $this->world->fresh($thread)->lastActivityAt()->format('Y-m-d H:i:s'));
        self::assertSame('First.', $this->world->freshPost($first)->body());
        $events = $this->world->events->all();
        self::assertCount(2, $events);
        self::assertInstanceOf(ReplyPosted::class, $events[1]);
        self::assertSame([$second->id(), $thread->id(), 'cy', $first->id()], [$events[1]->postId, $events[1]->threadId, $events[1]->author, $events[1]->parentId]);
    }

    public function testAReplyAnswersAPostOfItsOwnThread(): void
    {
        $thread = $this->world->thread();
        $other = $this->world->thread();
        $elsewhere = $this->world->replies->reply($other->id(), 'bob', 'Elsewhere.');

        self::assertThrown(ActionNotAllowed::class, 'A reply answers a post of its own thread.', fn (): Post => $this->world->replies->reply($thread->id(), 'cy', 'Lost.', $elsewhere->id()));
        self::assertThrown(PostNotFound::class, 'No post', fn (): Post => $this->world->replies->reply($thread->id(), 'cy', 'Lost.', '01JKQ00000000000000000000Z'));
    }

    public function testAClosedThreadTakesRepliesFromModeratorsOnly(): void
    {
        $thread = $this->world->thread();
        $this->world->threads->close($thread->id(), 'mod');

        self::assertThrown(PostingRefused::class, 'The thread is closed.', fn (): Post => $this->world->replies->reply($thread->id(), 'bob', 'Late.'));
        self::assertSame('mod', $this->world->replies->reply($thread->id(), 'mod', 'Closing words.')->author());
    }

    public function testAHiddenThreadTakesRepliesFromModeratorsOnly(): void
    {
        $thread = $this->world->thread();
        $this->world->threads->show($thread->id(), 'mod', Visibility::Hidden);

        self::assertThrown(ActionNotAllowed::class, 'The thread is hidden.', fn (): Post => $this->world->replies->reply($thread->id(), 'bob', 'Hello?'));
        self::assertSame('mod', $this->world->replies->reply($thread->id(), 'mod', 'Noted.')->author());
    }

    public function testAnArchivedThreadTakesNoReply(): void
    {
        $thread = $this->world->thread();
        $this->world->threads->archive($thread->id(), 'mod');

        self::assertThrown(ActionNotAllowed::class, 'The thread is archived.', fn (): Post => $this->world->replies->reply($thread->id(), 'mod', 'Too late.'));
    }

    public function testThePolicyAndTheBlocks(): void
    {
        $thread = $this->world->thread('grumpy');
        $open = $this->world->thread();
        $byGrumpy = $this->world->replies->reply($open->id(), 'grumpy', 'Leave me be.');

        self::assertThrown(ActionNotAllowed::class, 'You only read.', fn (): Post => $this->world->replies->reply($open->id(), 'quiet', 'Psst.'));
        self::assertThrown(ActionNotAllowed::class, 'does not take replies from you', fn (): Post => $this->world->replies->reply($thread->id(), 'bob', 'Hi!'));
        self::assertThrown(ActionNotAllowed::class, 'does not take replies from you', fn (): Post => $this->world->replies->reply($open->id(), 'bob', 'Hi!', $byGrumpy->id()));
        self::assertSame('grumpy', $this->world->replies->reply($thread->id(), 'grumpy', 'Talking to myself.')->author());
        self::assertSame($byGrumpy->id(), $this->world->replies->reply($open->id(), 'mod', 'Moderators reply anyway.', $byGrumpy->id())->parentId());
        self::assertSame('bob', $this->world->replies->reply($open->id(), 'bob', 'To the opening.')->author());
    }

    public function testTheSlowModeOfTheForumAndOfTheThread(): void
    {
        $this->world->forums->slowDown('general', 60);
        $thread = $this->world->thread();
        $this->world->replies->reply($thread->id(), 'bob', 'One.');
        $this->world->clock->modify('+20 seconds');

        try {
            $this->world->replies->reply($thread->id(), 'bob', 'Two.');
            self::fail('The slow mode let a reply through.');
        } catch (PostingRefused $postingRefused) {
            self::assertSame(40, $postingRefused->retryAfter);
            self::assertStringContainsString('one reply every 60 seconds', $postingRefused->getMessage());
        }

        self::assertSame('cy', $this->world->replies->reply($thread->id(), 'cy', 'Another member.')->author());
        self::assertSame('mod', $this->world->replies->reply($thread->id(), 'mod', 'A moderator.')->author());
        self::assertSame('mod', $this->world->replies->reply($thread->id(), 'mod', 'Again.')->author());
        $this->world->clock->modify('+40 seconds');
        self::assertSame('Two.', $this->world->replies->reply($thread->id(), 'bob', 'Two.')->body());

        $this->world->threads->slowDown($thread->id(), 'mod', 0);
        self::assertSame('Three.', $this->world->replies->reply($thread->id(), 'bob', 'Three.')->body());
        $this->world->threads->slowDown($thread->id(), 'mod', 3600);
        $this->world->clock->modify('+3599 seconds');
        self::assertThrown(PostingRefused::class, 'every 3600 seconds', fn (): Post => $this->world->replies->reply($thread->id(), 'bob', 'Four.'));
        $this->world->clock->modify('+1 second');
        self::assertSame('Four.', $this->world->replies->reply($thread->id(), 'bob', 'Four.')->body());
    }

    public function testNewAccountsReplyAFewTimesADayWithoutLinks(): void
    {
        $world = new World(repliesPerDay: 2);
        $thread = $world->thread();

        self::assertThrown(PostingRefused::class, 'no links yet', static fn (): Post => $world->replies->reply($thread->id(), 'newbie', 'See https://example.org'));
        $world->replies->reply($thread->id(), 'newbie', 'One.');
        $world->replies->reply($thread->id(), 'newbie', 'Two.');
        self::assertThrown(PostingRefused::class, 'at most 2 replies a day', static fn (): Post => $world->replies->reply($thread->id(), 'newbie', 'Three.'));
        self::assertSame('Old hand.', $world->replies->reply($thread->id(), 'bob', 'Old hand.')->body());
    }

    public function testNewAccountsPostLinksWhenAllowed(): void
    {
        $world = new World(links: true);
        $thread = $world->threads->start('newbie', 'general', 'A link', 'https://example.org/', null);

        self::assertSame('See https://example.org', $world->replies->reply($thread->id(), 'newbie', 'See https://example.org')->body());
    }

    public function testRevising(): void
    {
        $thread = $this->world->thread();
        $reply = $this->world->replies->reply($thread->id(), 'bob', 'Draft.');
        $this->world->clock->modify('+2 minutes');
        $this->world->replies->revise($reply->id(), 'bob', 'Final.');

        self::assertSame('Final.', $this->world->freshPost($reply)->body());
        self::assertSame('2026-12-02 10:03:00', $this->world->freshPost($reply)->editedAt()?->format('Y-m-d H:i:s'));
        self::assertSame('By a moderator.', $this->world->replies->revise($reply->id(), 'mod', 'By a moderator.')->body());
        self::assertThrown(ActionNotAllowed::class, 'Only its author or a moderator revises a reply.', fn (): Post => $this->world->replies->revise($reply->id(), 'cy', 'Mine.'));

        $this->world->threads->close($thread->id(), 'mod');
        self::assertThrown(PostingRefused::class, 'The thread is closed.', fn (): Post => $this->world->replies->revise($reply->id(), 'bob', 'After closing.'));
        self::assertSame('Moderated.', $this->world->replies->revise($reply->id(), 'mod', 'Moderated.')->body());
    }

    public function testANewAccountRevisesWithoutLinks(): void
    {
        $thread = $this->world->thread();
        $reply = $this->world->replies->reply($thread->id(), 'newbie', 'Draft.');

        self::assertThrown(PostingRefused::class, 'no links yet', fn (): Post => $this->world->replies->revise($reply->id(), 'newbie', 'www.example.org'));
    }

    public function testDeleting(): void
    {
        $thread = $this->world->thread();
        $reply = $this->world->replies->reply($thread->id(), 'bob', 'Oops.');
        $answer = $this->world->replies->reply($thread->id(), 'cy', 'Answer.', $reply->id());
        $this->world->votes->vote($reply->id(), 'cy');
        $this->world->events->clear();

        self::assertThrown(ActionNotAllowed::class, 'Only its author or a moderator deletes a reply.', fn () => $this->world->replies->delete($reply->id(), 'cy'));
        $this->world->replies->delete($reply->id(), 'bob');

        self::assertNull($this->world->repository->findPost($reply->id()));
        self::assertSame(0, $this->world->repository->countVotes($reply->id()));
        self::assertSame($reply->id(), $answer->parentId());
        self::assertSame(1, $this->world->fresh($thread)->replyCount());
        $event = $this->world->events->all()[0];
        self::assertInstanceOf(PostDeleted::class, $event);
        self::assertSame([$reply->id(), $thread->id(), 'bob'], [$event->postId, $event->threadId, $event->by]);

        $this->world->replies->delete($answer->id(), 'mod');
        self::assertSame(0, $this->world->fresh($thread)->replyCount());
        self::assertEquals($this->world->fresh($thread)->createdAt(), $this->world->fresh($thread)->lastActivityAt());
    }

    public function testHidingRecountsTheThread(): void
    {
        $thread = $this->world->thread();
        $reply = $this->world->replies->reply($thread->id(), 'bob', 'Rude.');
        $this->world->events->clear();

        $this->world->replies->show($reply->id(), 'mod', Visibility::Hidden);
        $this->world->replies->show($reply->id(), 'mod', Visibility::Hidden);
        self::assertTrue($this->world->freshPost($reply)->isHidden());
        self::assertSame(0, $this->world->fresh($thread)->replyCount());

        $this->world->replies->show($reply->id(), 'mod', Visibility::Visible);
        self::assertSame(1, $this->world->fresh($thread)->replyCount());

        $events = $this->world->events->all();
        self::assertCount(2, $events);
        self::assertInstanceOf(VisibilityChanged::class, $events[0]);
        self::assertSame([$reply->id(), $thread->id(), 'hidden', 'mod'], [$events[0]->subjectId, $events[0]->threadId, $events[0]->visibility, $events[0]->by]);
        self::assertThrown(ActionNotAllowed::class, 'Only a moderator hides or shows a reply.', fn (): Post => $this->world->replies->show($reply->id(), 'bob', Visibility::Hidden));
    }

    public function testAThreadHoldsAtMostSoManyReplies(): void
    {
        $thread = $this->world->thread();

        for ($i = 1; $i < Replies::MAX_PER_THREAD; ++$i) {
            $this->world->repository->savePost(new Post(\sprintf('01JKP%021d', $i), $thread->id(), 'bob', 'Filler.', null, $this->world->clock->now()));
        }

        self::assertSame('The last.', $this->world->replies->reply($thread->id(), 'mod', 'The last.')->body());
        self::assertThrown(PostingRefused::class, 'at most 10000 replies', fn (): Post => $this->world->replies->reply($thread->id(), 'mod', 'One more.'));
    }
}
