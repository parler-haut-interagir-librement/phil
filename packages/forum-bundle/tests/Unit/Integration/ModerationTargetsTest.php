<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Tests\Unit\Integration;

use Phil\ForumBundle\Application\Replies;
use Phil\ForumBundle\Application\Threads;
use Phil\ForumBundle\Domain\Enum\Visibility;
use Phil\ForumBundle\Domain\Event\PostDeleted;
use Phil\ForumBundle\Domain\Event\ThreadDeleted;
use Phil\ForumBundle\Domain\Model\Post;
use Phil\ForumBundle\Integration\Moderation\ForumPostTarget;
use Phil\ForumBundle\Integration\Moderation\ForumThreadTarget;
use Phil\ForumBundle\Tests\Unit\Fixture\World;
use Phil\ModerationBundle\Domain\Status\DecisionAction;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ForumThreadTarget::class)]
#[CoversClass(ForumPostTarget::class)]
#[CoversClass(Threads::class)]
#[CoversClass(Replies::class)]
final class ModerationTargetsTest extends TestCase
{
    private World $world;

    private ForumThreadTarget $threads;

    private ForumPostTarget $posts;

    protected function setUp(): void
    {
        $this->world = new World();
        $this->posts = new ForumPostTarget($this->world->repository, $this->world->replies);
        $this->threads = new ForumThreadTarget($this->world->repository, $this->world->threads, $this->posts);
    }

    public function testTheTypes(): void
    {
        self::assertSame('forum.thread', $this->threads->type());
        self::assertSame('forum.post', $this->posts->type());
        self::assertSame('moderation', ForumThreadTarget::BY);
    }

    public function testAThreadIsDescribedByItsTitleTextAndAuthor(): void
    {
        $text = $this->world->thread('ana', 'general', 'Hello there');
        $link = $this->world->thread('bob', 'general', 'A link', 'https://example.org/page');

        $view = $this->threads->describe($text->id());
        self::assertNotNull($view);
        self::assertSame(['Hello there', 'Its text.', null, 'ana'], [$view->title, $view->excerpt, $view->url, $view->author?->value]);
        self::assertSame('https://example.org/page', $this->threads->describe($link->id())?->excerpt);
        self::assertNull($this->threads->describe('01JKT00000000000000000000Z'));
    }

    public function testAThreadWithALinkAndATextIsDescribedByItsText(): void
    {
        $both = $this->world->threads->start('ana', 'general', 'Both', 'https://example.org/page', 'The text.');

        self::assertSame('The text.', $this->threads->describe($both->id())?->excerpt);
    }

    public function testAReplyWhoseThreadIsGoneIsNotDescribed(): void
    {
        $this->world->repository->savePost(new Post('01JKP00000000000000000000A', '01JKT00000000000000000000Z', 'bob', 'Orphan.', null, $this->world->clock->now()));

        self::assertNull($this->posts->describe('01JKP00000000000000000000A'));
    }

    public function testAReplyIsDescribedByItsThreadTitleAndItsText(): void
    {
        $thread = $this->world->thread('ana', 'general', 'Hello there');
        $reply = $this->world->replies->reply($thread->id(), 'bob', 'A reply.');

        $view = $this->posts->describe($reply->id());
        self::assertNotNull($view);
        self::assertSame(['Hello there', 'A reply.', null, 'bob'], [$view->title, $view->excerpt, $view->url, $view->author?->value]);
        self::assertNull($this->posts->describe('01JKT00000000000000000000Z'));

        $this->world->repository->remove($thread);
        self::assertNull($this->posts->describe($reply->id()));
    }

    public function testTheDecisionsHideShowAndDeleteAThread(): void
    {
        $thread = $this->world->thread();
        $this->world->events->clear();

        $this->threads->apply($thread->id(), DecisionAction::Dismiss);
        $this->threads->apply($thread->id(), DecisionAction::Warn);
        self::assertSame(Visibility::Visible, $this->world->fresh($thread)->visibility());
        $this->threads->apply($thread->id(), DecisionAction::Hide);
        self::assertSame(Visibility::Hidden, $this->world->fresh($thread)->visibility());
        $this->threads->apply($thread->id(), DecisionAction::Restore);
        self::assertSame(Visibility::Visible, $this->world->fresh($thread)->visibility());
        $this->threads->apply($thread->id(), DecisionAction::Hide);
        $this->threads->apply($thread->id(), DecisionAction::Approve);
        self::assertSame(Visibility::Visible, $this->world->fresh($thread)->visibility());
        self::assertSame(['VisibilityChanged', 'VisibilityChanged', 'VisibilityChanged', 'VisibilityChanged'], $this->world->eventNames());

        $this->threads->apply($thread->id(), DecisionAction::Remove);
        self::assertNull($this->world->repository->find($thread->id()));
        $events = $this->world->events->all();
        self::assertInstanceOf(ThreadDeleted::class, $events[0]);
        self::assertSame('moderation', $events[0]->by);
        $this->threads->apply($thread->id(), DecisionAction::Hide);
        self::assertCount(1, $this->world->events->all());
    }

    public function testAReportOnAThreadMergedSinceConcernsTheReplyMadeOfItsOpening(): void
    {
        $from = $this->world->thread('ana', 'general', 'The duplicate');
        $into = $this->world->thread('bob', 'general', 'The original');
        $this->world->splits->merge($from->id(), $into->id(), 'mod');

        $view = $this->threads->describe($from->id());
        self::assertSame(['The original', 'Its text.', 'ana'], [$view?->title, $view?->excerpt, $view?->author?->value]);

        $this->threads->apply($from->id(), DecisionAction::Hide);
        self::assertTrue($this->world->repository->findPost($from->id())?->isHidden());

        $this->threads->apply($from->id(), DecisionAction::Remove);
        self::assertNull($this->world->repository->findPost($from->id()));
        self::assertNull($this->threads->describe($from->id()));
        self::assertSame($into->id(), $this->world->fresh($from)->mergedInto());
    }

    public function testTheDecisionsHideShowAndDeleteAReply(): void
    {
        $thread = $this->world->thread();
        $reply = $this->world->replies->reply($thread->id(), 'bob', 'A reply.');
        $this->world->events->clear();

        $this->posts->apply($reply->id(), DecisionAction::Dismiss);
        $this->posts->apply($reply->id(), DecisionAction::Warn);
        self::assertSame(Visibility::Visible, $this->world->freshPost($reply)->visibility());
        $this->posts->apply($reply->id(), DecisionAction::Hide);
        self::assertSame(Visibility::Hidden, $this->world->freshPost($reply)->visibility());
        self::assertSame(0, $this->world->fresh($thread)->replyCount());
        $this->posts->apply($reply->id(), DecisionAction::Restore);
        self::assertSame(1, $this->world->fresh($thread)->replyCount());
        $this->posts->apply($reply->id(), DecisionAction::Hide);
        $this->posts->apply($reply->id(), DecisionAction::Approve);
        self::assertSame(Visibility::Visible, $this->world->freshPost($reply)->visibility());
        self::assertSame(['VisibilityChanged', 'VisibilityChanged', 'VisibilityChanged', 'VisibilityChanged'], $this->world->eventNames());

        $this->posts->apply($reply->id(), DecisionAction::Remove);
        self::assertNull($this->world->repository->findPost($reply->id()));
        $events = $this->world->events->all();
        self::assertInstanceOf(PostDeleted::class, $events[0]);
        self::assertSame('moderation', $events[0]->by);
        $this->posts->apply($reply->id(), DecisionAction::Hide);
        self::assertCount(1, $this->world->events->all());
    }
}
