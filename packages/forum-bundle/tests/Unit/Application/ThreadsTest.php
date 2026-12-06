<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\ForumBundle\Application\Board;
use Phil\ForumBundle\Application\PostingRules;
use Phil\ForumBundle\Application\Threads;
use Phil\ForumBundle\Domain\Enum\TimerAction;
use Phil\ForumBundle\Domain\Enum\Visibility;
use Phil\ForumBundle\Domain\Event\ThreadArchived;
use Phil\ForumBundle\Domain\Event\ThreadClosed;
use Phil\ForumBundle\Domain\Event\ThreadDeleted;
use Phil\ForumBundle\Domain\Event\ThreadMoved;
use Phil\ForumBundle\Domain\Event\ThreadOpened;
use Phil\ForumBundle\Domain\Event\ThreadStarted;
use Phil\ForumBundle\Domain\Event\VisibilityChanged;
use Phil\ForumBundle\Domain\Exception\ActionNotAllowed;
use Phil\ForumBundle\Domain\Exception\ForumNotFound;
use Phil\ForumBundle\Domain\Exception\InvalidForum;
use Phil\ForumBundle\Domain\Exception\ModerationRefused;
use Phil\ForumBundle\Domain\Exception\PostingRefused;
use Phil\ForumBundle\Domain\Exception\ThreadNotFound;
use Phil\ForumBundle\Domain\Model\Thread;
use Phil\ForumBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\ForumBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Threads::class)]
#[CoversClass(Board::class)]
#[CoversClass(PostingRules::class)]
final class ThreadsTest extends TestCase
{
    use AssertsThrown;

    private World $world;

    protected function setUp(): void
    {
        $this->world = new World();
    }

    public function testAThreadHoldsALinkATextOrBoth(): void
    {
        $link = $this->world->threads->start('ana', 'general', 'A link', 'HTTPS://Example.ORG:443/a/../b', null, ['news']);
        $text = $this->world->threads->start('ana', 'general', 'A text', null, 'Some text.');
        $both = $this->world->threads->start('ana', 'general', 'Both', 'https://example.org/', 'And text.');

        self::assertSame('https://example.org/b', $link->link());
        self::assertNull($link->body());
        self::assertSame(['news'], $link->tags());
        self::assertSame('Some text.', $text->body());
        self::assertNull($text->link());
        self::assertSame(['https://example.org/', 'And text.'], [$both->link(), $both->body()]);
        self::assertSame($link->title(), $this->world->fresh($link)->title());
        self::assertSame('2026-12-02 10:00:00', $link->createdAt()->format('Y-m-d H:i:s'));
        self::assertGreaterThan(0.0, $link->hotKey());
        self::assertSame(['ThreadStarted', 'ThreadStarted', 'ThreadStarted'], $this->world->eventNames());
    }

    public function testTheEventCarriesIdentifiers(): void
    {
        $thread = $this->world->thread('ana', 'course/week-1');
        $event = $this->world->events->all()[0];

        self::assertInstanceOf(ThreadStarted::class, $event);
        self::assertSame([$thread->id(), 'course/week-1', 'ana'], [$event->threadId, $event->forum, $event->author]);
    }

    public function testAThreadNeedsALinkOrAText(): void
    {
        self::assertThrown(InvalidForum::class, 'a link, a text or both', fn (): Thread => $this->world->threads->start('ana', 'general', 'Empty', ' ', "\n"));
        self::assertThrown(ForumNotFound::class, 'No forum "nowhere"', fn (): Thread => $this->world->threads->start('ana', 'nowhere', 'Lost', null, 'Text.'));
        self::assertThrown(InvalidForum::class, 'offers no tag "bugs"', fn (): Thread => $this->world->threads->start('ana', 'general', 'Tagged', null, 'Text.', ['bugs']));
        self::assertSame([], $this->world->eventNames());
    }

    public function testThePolicyDecidesWhoStartsAThread(): void
    {
        self::assertThrown(ActionNotAllowed::class, 'You are banned.', fn (): Thread => $this->world->threads->start('banned', 'general', 'Spam', null, 'Text.'));
        self::assertThrown(ActionNotAllowed::class, 'Staff only.', fn (): Thread => $this->world->threads->start('ana', 'staff', 'Hello', null, 'Text.'));
        self::assertSame('staff', $this->world->threads->start('mod', 'staff', 'Hello', null, 'Text.')->forum());
        $this->world->threads->start('ana', 'course/week-1', 'Week one', null, 'Text.');
        self::assertSame(['course', 'course/week-1'], array_pop($this->world->policy->paths));
    }

    public function testNewAccountsAreLimitedButNotModerators(): void
    {
        self::assertThrown(PostingRefused::class, 'no links yet', fn (): Thread => $this->world->threads->start('newbie', 'general', 'Look', 'https://example.org/', null));
        self::assertThrown(PostingRefused::class, 'no links yet', fn (): Thread => $this->world->threads->start('newbie', 'general', 'Look', null, 'At www.example.org'));

        for ($i = 0; $i < 3; ++$i) {
            $this->world->thread('newbie');
        }

        self::assertThrown(PostingRefused::class, 'at most 3 threads a day', fn (): Thread => $this->world->thread('newbie'));
        self::assertSame(3, $this->world->repository->countThreadsSince('newbie', new DateTimeImmutable('2026-12-01 UTC')));
        $this->world->clock->modify('+1 day');
        self::assertSame('newbie', $this->world->thread('newbie')->author());
    }

    public function testRevisingByTheAuthorOrAModerator(): void
    {
        $thread = $this->world->thread();
        $this->world->clock->modify('+5 minutes');
        $this->world->threads->revise($thread->id(), 'ana', 'A better title', 'https://example.org/', 'New text.', ['help']);

        self::assertSame(['A better title', 'https://example.org/', 'New text.', ['help']], [$this->world->fresh($thread)->title(), $this->world->fresh($thread)->link(), $this->world->fresh($thread)->body(), $this->world->fresh($thread)->tags()]);
        self::assertSame('2026-12-02 10:06:00', $this->world->fresh($thread)->editedAt()?->format('Y-m-d H:i:s'));

        $this->world->threads->revise($thread->id(), 'mod', 'By a moderator', null, 'Text.');
        self::assertSame('By a moderator', $this->world->fresh($thread)->title());
        self::assertSame([], $thread->tags());
        self::assertThrown(ActionNotAllowed::class, 'Only its author or a moderator revises a thread.', fn (): Thread => $this->world->threads->revise($thread->id(), 'bob', 'Mine now', null, 'Text.'));
    }

    public function testANewAccountRevisesWithoutAddingLinks(): void
    {
        $thread = $this->world->thread('newbie');

        self::assertThrown(PostingRefused::class, 'no links yet', fn (): Thread => $this->world->threads->revise($thread->id(), 'newbie', 'Now with a link', 'https://example.org/', null));
        self::assertThrown(PostingRefused::class, 'no links yet', fn (): Thread => $this->world->threads->revise($thread->id(), 'newbie', 'Now with a link', null, 'See http://example.org'));
        self::assertSame('Revised', $this->world->threads->revise($thread->id(), 'newbie', 'Revised', null, 'Still no link.')->title());
    }

    public function testDeletingByTheAuthorBeforeRepliesOrByAModerator(): void
    {
        $thread = $this->world->thread();
        $other = $this->world->thread();
        $this->world->replies->reply($other->id(), 'bob', 'A reply.');
        $this->world->events->clear();

        self::assertThrown(ActionNotAllowed::class, 'Only its author deletes a thread, before it has replies, or a moderator.', fn () => $this->world->threads->delete($thread->id(), 'bob'));
        self::assertThrown(ActionNotAllowed::class, 'before it has replies', fn () => $this->world->threads->delete($other->id(), 'ana'));

        $this->world->threads->delete($thread->id(), 'ana');
        $this->world->threads->delete($other->id(), 'mod');

        self::assertNull($this->world->repository->find($thread->id()));
        self::assertNull($this->world->repository->find($other->id()));
        $events = $this->world->events->all();
        self::assertInstanceOf(ThreadDeleted::class, $events[1]);
        self::assertSame([$other->id(), 'general', 'mod'], [$events[1]->threadId, $events[1]->forum, $events[1]->by]);
        self::assertThrown(ThreadNotFound::class, 'No thread', fn () => $this->world->threads->delete($thread->id(), 'mod'));
    }

    public function testAHiddenReplyStillKeepsTheAuthorFromDeleting(): void
    {
        $thread = $this->world->thread();
        $reply = $this->world->replies->reply($thread->id(), 'bob', 'A reply.');
        $this->world->replies->show($reply->id(), 'mod', Visibility::Hidden);

        self::assertSame(0, $thread->replyCount());
        self::assertThrown(ActionNotAllowed::class, 'before it has replies', fn () => $this->world->threads->delete($thread->id(), 'ana'));
    }

    public function testTheAuthorDoesNotDeleteAMergedThread(): void
    {
        $thread = $this->world->thread();
        $into = $this->world->thread('bob');
        $this->world->splits->merge($thread->id(), $into->id(), 'mod');

        self::assertThrown(ActionNotAllowed::class, 'before it has replies', fn () => $this->world->threads->delete($thread->id(), 'ana'));
    }

    public function testPinningClosingAndOpening(): void
    {
        $thread = $this->world->thread();
        $this->world->events->clear();

        self::assertTrue($this->world->threads->pin($thread->id(), 'mod')->isPinned());
        self::assertFalse($this->world->threads->pin($thread->id(), 'mod', false)->isPinned());
        self::assertTrue($this->world->threads->close($thread->id(), 'mod')->isClosed());
        $this->world->clock->modify('+1 hour');
        $this->world->threads->close($thread->id(), 'mod');
        self::assertSame('2026-12-02 10:01:00', $this->world->fresh($thread)->closedAt()?->format('Y-m-d H:i:s'));
        self::assertFalse($this->world->threads->open($thread->id(), 'mod')->isClosed());
        $this->world->threads->open($thread->id(), 'mod');

        $events = $this->world->events->all();
        self::assertCount(2, $events);
        self::assertInstanceOf(ThreadClosed::class, $events[0]);
        self::assertSame([$thread->id(), 'mod'], [$events[0]->threadId, $events[0]->by]);
        self::assertInstanceOf(ThreadOpened::class, $events[1]);
        self::assertSame([$thread->id(), 'mod'], [$events[1]->threadId, $events[1]->by]);

        foreach (['pin' => fn (): Thread => $this->world->threads->pin($thread->id(), 'ana'), 'close' => fn (): Thread => $this->world->threads->close($thread->id(), 'ana'), 'open' => fn (): Thread => $this->world->threads->open($thread->id(), 'ana')] as $what => $call) {
            self::assertThrown(ActionNotAllowed::class, 'Only a moderator '.$what.'s a thread.', $call);
        }
    }

    public function testPinningAndSlowingDownAreSaved(): void
    {
        $thread = $this->world->thread();
        $this->world->threads->pin($thread->id(), 'mod');
        $this->world->threads->slowDown($thread->id(), 'mod', 45);

        self::assertSame([true, 45], [$this->world->fresh($thread)->isPinned(), $this->world->fresh($thread)->slowMode()]);
    }

    public function testAnAuthorDeletesOnlyAThreadWithoutReplies(): void
    {
        $thread = $this->world->thread();
        $this->world->replies->reply($thread->id(), 'bob', 'Late.');
        $this->world->store->forget();

        self::assertThrown(ActionNotAllowed::class, 'before it has replies', fn () => $this->world->threads->delete($thread->id(), 'ana'));
        self::assertSame([[$thread->id(), true, 1, 0]], $this->world->store->argumentsOf('postsIn'));
    }

    public function testArchivingIsForGood(): void
    {
        $thread = $this->world->thread();
        $this->world->threads->pin($thread->id(), 'mod');
        $this->world->threads->schedule($thread->id(), 'mod', TimerAction::Close, new DateTimeImmutable('2026-12-03 UTC'));
        $this->world->events->clear();
        $this->world->threads->archive($thread->id(), 'mod');

        self::assertTrue($this->world->fresh($thread)->isArchived());
        self::assertFalse($this->world->fresh($thread)->isPinned());
        self::assertNull($this->world->fresh($thread)->timerAction());
        self::assertInstanceOf(ThreadArchived::class, $this->world->events->all()[0]);
        self::assertSame('mod', $this->world->events->all()[0]->by);
        self::assertThrown(ActionNotAllowed::class, 'The thread is archived.', fn (): Thread => $this->world->threads->open($thread->id(), 'mod'));
        self::assertThrown(ActionNotAllowed::class, 'Only a moderator archives a thread.', fn (): Thread => $this->world->threads->archive($this->world->thread()->id(), 'ana'));
    }

    public function testHidingIsForModeratorsAndDispatchedOncePerChange(): void
    {
        $thread = $this->world->thread();
        $this->world->events->clear();
        $this->world->threads->show($thread->id(), 'mod', Visibility::Hidden);
        $this->world->threads->show($thread->id(), 'mod', Visibility::Hidden);
        $this->world->threads->show($thread->id(), 'mod', Visibility::Visible);

        $events = $this->world->events->all();
        self::assertCount(2, $events);
        self::assertInstanceOf(VisibilityChanged::class, $events[0]);
        self::assertSame([$thread->id(), $thread->id(), 'hidden', 'mod'], [$events[0]->subjectId, $events[0]->threadId, $events[0]->visibility, $events[0]->by]);
        self::assertInstanceOf(VisibilityChanged::class, $events[1]);
        self::assertSame('visible', $events[1]->visibility);
        self::assertSame(Visibility::Visible, $this->world->fresh($thread)->visibility());
        self::assertThrown(ActionNotAllowed::class, 'Only a moderator hides or shows a thread.', fn (): Thread => $this->world->threads->show($thread->id(), 'ana', Visibility::Hidden));
    }

    public function testMovingKeepsTheTagsTheOtherForumOffers(): void
    {
        $this->world->forums->offerTags('course', ['help', 'exam']);
        $thread = $this->world->threads->start('ana', 'general', 'Moving', null, 'Text.', ['news', 'help']);
        $this->world->events->clear();
        $this->world->threads->move($thread->id(), 'mod', 'course');

        self::assertSame('course', $this->world->fresh($thread)->forum());
        self::assertSame(['help'], $this->world->fresh($thread)->tags());
        $event = $this->world->events->all()[0];
        self::assertInstanceOf(ThreadMoved::class, $event);
        self::assertSame([$thread->id(), 'general', 'course', 'mod'], [$event->threadId, $event->from, $event->to, $event->by]);

        self::assertThrown(ModerationRefused::class, 'in that forum already', fn (): Thread => $this->world->threads->move($thread->id(), 'mod', 'course'));
        self::assertThrown(ActionNotAllowed::class, 'Only a moderator moves a thread.', fn (): Thread => $this->world->threads->move($thread->id(), 'tutor', 'general'));
        self::assertSame('course/week-1', $this->world->threads->move($thread->id(), 'tutor', 'course/week-1')->forum());
    }

    public function testATutorModeratesTheForumsUnderTheirs(): void
    {
        $thread = $this->world->thread('ana', 'course/week-1');

        self::assertTrue($this->world->threads->pin($thread->id(), 'tutor')->isPinned());
        self::assertThrown(ActionNotAllowed::class, 'Only a moderator pins a thread.', fn (): Thread => $this->world->threads->pin($this->world->thread()->id(), 'tutor'));
    }

    public function testSlowingAThreadDown(): void
    {
        $thread = $this->world->thread();

        self::assertSame(60, $this->world->threads->slowDown($thread->id(), 'mod', 60)->slowMode());
        self::assertNull($this->world->threads->slowDown($thread->id(), 'mod', null)->slowMode());
        self::assertThrown(InvalidForum::class, 'A slow mode is 0 to 86400 seconds.', fn (): Thread => $this->world->threads->slowDown($thread->id(), 'mod', 86_401));
        self::assertThrown(ActionNotAllowed::class, 'Only a moderator slows a thread down.', fn (): Thread => $this->world->threads->slowDown($thread->id(), 'ana', 60));
    }

    public function testTimers(): void
    {
        $thread = $this->world->thread();
        $at = new DateTimeImmutable('2026-12-09 10:00 UTC');
        $this->world->threads->schedule($thread->id(), 'mod', TimerAction::Archive, $at);

        self::assertSame(TimerAction::Archive, $this->world->fresh($thread)->timerAction());
        self::assertEquals($at, $this->world->fresh($thread)->timerAt());

        $this->world->threads->clearTimer($thread->id(), 'mod');
        self::assertNull($this->world->fresh($thread)->timerAction());
        self::assertNull($this->world->fresh($thread)->timerAt());

        $now = $this->world->clock->now();
        self::assertThrown(InvalidForum::class, 'within 3650 days to come', fn (): Thread => $this->world->threads->schedule($thread->id(), 'mod', TimerAction::Close, $now));
        self::assertThrown(InvalidForum::class, 'within 3650 days', fn (): Thread => $this->world->threads->schedule($thread->id(), 'mod', TimerAction::Close, $now->modify('+3651 days')));
        self::assertSame(TimerAction::Open, $this->world->threads->schedule($thread->id(), 'mod', TimerAction::Open, $now->modify('+3650 days'))->timerAction());
        self::assertSame(TimerAction::Close, $this->world->threads->schedule($thread->id(), 'mod', TimerAction::Close, $now->modify('+1 second'))->timerAction());
        self::assertThrown(ActionNotAllowed::class, 'Only a moderator sets a timer.', fn (): Thread => $this->world->threads->schedule($thread->id(), 'ana', TimerAction::Close, $at));
        self::assertThrown(ActionNotAllowed::class, 'Only a moderator removes a timer.', fn (): Thread => $this->world->threads->clearTimer($thread->id(), 'ana'));
    }

    public function testAMergedThreadTakesNoChange(): void
    {
        $thread = $this->world->thread();
        $into = $this->world->thread();
        $this->world->splits->merge($thread->id(), $into->id(), 'mod');

        self::assertThrown(ActionNotAllowed::class, 'merged into another', fn (): Thread => $this->world->threads->pin($thread->id(), 'mod'));
        self::assertThrown(ActionNotAllowed::class, 'merged into another', fn (): Thread => $this->world->threads->revise($thread->id(), 'ana', 'Again', null, 'Text.'));
    }

    public function testErasingDispatchesWhoDidIt(): void
    {
        $thread = $this->world->thread();
        $this->world->events->clear();
        $this->world->threads->erase($thread, 'moderation');

        self::assertNull($this->world->repository->find($thread->id()));
        self::assertSame('moderation', $this->world->events->all()[0]->by ?? null);
    }
}
