<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use DateTimeZone;
use Phil\DoctrineBehaviours\Version\RecordVersion;
use Phil\ForumBundle\Domain\Enum\TimerAction;
use Phil\ForumBundle\Domain\Enum\Visibility;
use Phil\ForumBundle\Domain\Exception\InvalidForum;
use Phil\ForumBundle\Domain\FormerText;
use Phil\ForumBundle\Domain\Model\Forum;
use Phil\ForumBundle\Domain\Model\Post;
use Phil\ForumBundle\Domain\Model\ReadMark;
use Phil\ForumBundle\Domain\Model\Thread;
use Phil\ForumBundle\Domain\Model\Vote;
use Phil\ForumBundle\Tests\Unit\Fixture\AssertsThrown;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Forum::class)]
#[CoversClass(Thread::class)]
#[CoversClass(Post::class)]
#[CoversClass(Vote::class)]
#[CoversClass(ReadMark::class)]
final class ModelTest extends TestCase
{
    use AssertsThrown;

    private const string T1 = '01JKT00000000000000000000A';

    private const string P1 = '01JKP00000000000000000000A';

    private static function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable($time.' UTC');
    }

    public function testAForum(): void
    {
        $forum = new Forum('course', ' Course ');

        self::assertSame(['course', 'Course', null, null, [], false, 0, null], [$forum->key(), $forum->title(), $forum->parent(), $forum->description(), $forum->tags(), $forum->requiresTag(), $forum->slowMode(), $forum->archiveAfterDays()]);

        $forum->offerTags(['exam', 'help', 'exam'], true);
        self::assertSame(['exam', 'help'], $forum->tags());
        self::assertTrue($forum->requiresTag());
        self::assertSame(['help'], $forum->checkTags(['help']));
        self::assertSame(['exam', 'help'], $forum->checkTags(['exam', 'help']));
        self::assertThrown(InvalidForum::class, 'carries at least one tag', static fn (): array => $forum->checkTags([]));
        self::assertThrown(InvalidForum::class, 'The forum offers no tag "news", "misc".', static fn (): array => $forum->checkTags(['help', 'news', 'misc']));
        self::assertThrown(InvalidForum::class, 'At most 5 tags.', static fn (): array => $forum->checkTags(['a', 'b', 'c', 'd', 'e', 'f']));
        self::assertThrown(InvalidForum::class, 'requires a tag offers at least one', static fn () => $forum->offerTags([], true));
        $forum->offerTags(array_map(static fn (int $i): string => 't'.$i, range(1, 50)), false);
        self::assertCount(50, $forum->tags());
        self::assertThrown(InvalidForum::class, 'At most 50 tags.', static fn () => $forum->offerTags(array_map(static fn (int $i): string => 't'.$i, range(1, 51)), false));
        $forum->offerTags([], false);
        self::assertSame([], $forum->checkTags([]));

        $forum->slowDown(0);
        $forum->slowDown(86_400);
        self::assertSame(86_400, $forum->slowMode());
        self::assertThrown(InvalidForum::class, 'A slow mode is 0 to 86400 seconds.', static fn () => $forum->slowDown(-1));
        self::assertThrown(InvalidForum::class, 'A slow mode is 0 to 86400 seconds.', static fn () => $forum->slowDown(86_401));

        $forum->archiveAfter(1);
        $forum->archiveAfter(3650);
        self::assertSame(3650, $forum->archiveAfterDays());
        self::assertThrown(InvalidForum::class, 'after 1 to 3650 days without activity, or never', static fn () => $forum->archiveAfter(0));
        self::assertThrown(InvalidForum::class, 'after 1 to 3650 days', static fn () => $forum->archiveAfter(3651));

        $forum->moveUnder('top');
        self::assertSame('top', $forum->parent());
        self::assertThrown(InvalidForum::class, 'A forum is not its own parent.', static fn () => $forum->moveUnder('course'));
        self::assertThrown(InvalidForum::class, 'A forum key', static fn (): Forum => new Forum('course', 'Course', ' bad'));
    }

    public function testAThread(): void
    {
        $thread = new Thread(self::T1, 'general', 'ana', 'A thread', null, 'Text.', ['help'], self::at('2026-12-01 10:00'));

        self::assertSame([self::T1, 'general', 'ana', 'A thread', null, 'Text.', ['help'], 0, 0, false, false, false, false, null, null, null, null, Visibility::Visible, 0.0, null], [
            $thread->id(), $thread->forum(), $thread->author(), $thread->title(), $thread->link(), $thread->body(), $thread->tags(), $thread->replyCount(), $thread->upvotes(),
            $thread->isPinned(), $thread->isClosed(), $thread->isArchived(), $thread->isHidden(), $thread->slowMode(), $thread->timerAction(), $thread->timerAt(), $thread->mergedInto(),
            $thread->visibility(), $thread->hotKey(), $thread->editedAt(),
        ]);
        self::assertEquals(self::at('2026-12-01 10:00'), $thread->lastActivityAt());
        self::assertEquals(self::at('2026-12-01 10:00'), $thread->keyRefreshUntil());
        self::assertEquals(self::at('2026-12-01 10:00'), $thread->keyRefreshedAt());

        $thread->revise('Revised', 'https://example.org', null, [], 'ana', self::at('2026-12-01 10:30'));
        self::assertSame(['https://example.org/', null], [$thread->link(), $thread->body()]);
        self::assertEquals(self::at('2026-12-01 10:30'), $thread->editedAt());

        $thread->countReplies(-2, self::at('2026-12-01 09:00'));
        self::assertSame(0, $thread->replyCount());
        self::assertEquals(self::at('2026-12-01 10:00'), $thread->lastActivityAt());
        $thread->countReplies(3, self::at('2026-12-01 12:00'));
        self::assertSame(3, $thread->replyCount());
        self::assertEquals(self::at('2026-12-01 12:00'), $thread->lastActivityAt());
        $thread->countReplies(0, null);
        self::assertEquals(self::at('2026-12-01 10:00'), $thread->lastActivityAt());
        $thread->countReplies(1, self::at('2026-12-01 10:00'));
        self::assertEquals(self::at('2026-12-01 10:00'), $thread->lastActivityAt());
        $thread->countVotes(-1);
        self::assertSame(0, $thread->upvotes());

        $thread->close(self::at('2026-12-01 13:00'));
        $thread->close(self::at('2026-12-01 14:00'));
        self::assertEquals(self::at('2026-12-01 13:00'), $thread->closedAt());
        $thread->open();
        self::assertNull($thread->closedAt());

        $thread->pin(true);
        $thread->schedule(TimerAction::Unpin, self::at('2026-12-02'));
        $thread->archive(self::at('2026-12-01 15:00'));
        $thread->archive(self::at('2026-12-01 16:00'));
        self::assertEquals(self::at('2026-12-01 15:00'), $thread->archivedAt());
        self::assertFalse($thread->isPinned());
        self::assertNull($thread->timerAt());

        $thread->slowDown(0);
        self::assertSame(0, $thread->slowMode());
        self::assertThrown(InvalidForum::class, 'A slow mode is 0 to 86400 seconds.', static fn () => $thread->slowDown(-1));
        self::assertThrown(InvalidForum::class, 'A slow mode is 0 to 86400 seconds.', static fn () => $thread->slowDown(86_401));
        $thread->slowDown(86_400);
        self::assertSame(86_400, $thread->slowMode());

        $thread->moveTo('course', ['exam']);
        self::assertSame(['course', ['exam']], [$thread->forum(), $thread->tags()]);

        self::assertFalse($thread->forget('bob', 'ghost'));
        self::assertTrue($thread->forget('ana', 'ghost'));
        self::assertSame('ghost', $thread->author());
        self::assertThrown(InvalidForum::class, 'A member', static fn (): bool => $thread->forget('ghost', 'a@b'));
    }

    public function testARevisionIsMentionedUnlessItIsQuietOrChangesNoText(): void
    {
        $thread = new Thread(self::T1, 'general', 'ana', 'A thread', null, 'Text.', [], self::at('2026-12-01 10:00'));

        $thread->revise('Revised', null, 'Text.', [], 'ana', self::at('2026-12-01 11:00'));
        self::assertEquals(self::at('2026-12-01 11:00'), $thread->editedAt());
        self::assertTrue($thread->revise('Revised again', null, 'Text.', [], 'mod', self::at('2026-12-01 11:30'), true));
        self::assertEquals(self::at('2026-12-01 11:00'), $thread->editedAt());
        self::assertSame(['Revised again', 'ana'], [$thread->title(), $thread->editedBy()]);

        self::assertFalse($thread->revise('Revised again', null, 'Text.', ['help'], 'mod', self::at('2026-12-01 12:00')));
        self::assertSame([['help'], 'ana'], [$thread->tags(), $thread->editedBy()]);

        self::assertTrue($thread->revise('Revised again', 'https://example.org/', 'Text.', [], 'mod', self::at('2026-12-01 12:00')));
        self::assertTrue($thread->revise('Revised again', 'https://example.org/', null, [], 'mod', self::at('2026-12-01 12:00')));
        self::assertSame('mod', $thread->editedBy());
        self::assertThrown(InvalidForum::class, 'A member', static fn (): bool => $thread->revise('Other', null, 'Text.', [], '', self::at('2026-12-01')));
        self::assertThrown(InvalidForum::class, 'title', static fn (): bool => $thread->revise('', null, 'Other.', ['news'], 'ana', self::at('2026-12-01')));
        self::assertSame(['Revised again', null, []], [$thread->title(), $thread->body(), $thread->tags()]);
    }

    public function testTheTimerIsClearedAndTheInstantsKeepTheirZone(): void
    {
        $thread = new Thread(self::T1, 'general', 'ana', 'A thread', null, 'Text.', [], self::at('2026-12-01 10:00'));
        $thread->schedule(TimerAction::Close, self::at('2026-12-02'));
        $thread->clearTimer();
        self::assertNull($thread->timerAt());
        self::assertNull($thread->timerAction());

        $tokyo = new DateTimeZone('Asia/Tokyo');
        $thread->countReplies(1, self::at('2026-12-01 10:00')->setTimezone($tokyo));
        self::assertSame('UTC', $thread->lastActivityAt()->getTimezone()->getName());

        $mark = new ReadMark(self::T1, 'cy', self::at('2026-12-01 11:00'));
        $mark->readUntil(self::at('2026-12-01 11:00')->setTimezone($tokyo));
        self::assertSame('UTC', $mark->readAt()->getTimezone()->getName());
    }

    public function testAThreadNeedsALinkOrAText(): void
    {
        self::assertThrown(InvalidForum::class, 'A thread holds a link, a text or both.', static fn (): Thread => new Thread(self::T1, 'general', 'ana', 'Empty', null, null, [], self::at('2026-12-01')));
        self::assertThrown(InvalidForum::class, 'At most 5 tags.', static fn (): Thread => new Thread(self::T1, 'general', 'ana', 'Tags', null, 'Text.', ['a', 'b', 'c', 'd', 'e', 'f'], self::at('2026-12-01')));
        self::assertThrown(InvalidForum::class, 'thread identifier', static fn (): Thread => new Thread('x', 'general', 'ana', 'Bad', null, 'Text.', [], self::at('2026-12-01')));
    }

    public function testMergingAThreadLeavesAPointer(): void
    {
        $thread = new Thread(self::T1, 'general', 'ana', 'A thread', null, 'Text.', [], self::at('2026-12-01 10:00'));
        $thread->countReplies(2, self::at('2026-12-01 11:00'));
        $thread->countVotes(4);
        $thread->pin(true);
        $thread->schedule(TimerAction::Close, self::at('2026-12-02'));
        $thread->rekey(2.5, self::at('2026-12-01 11:00'), self::at('2026-12-09'));
        $thread->mergeInto('01JKT00000000000000000000B');

        self::assertSame(['01JKT00000000000000000000B', 0, 0, false, null, 0.0], [$thread->mergedInto(), $thread->replyCount(), $thread->upvotes(), $thread->isPinned(), $thread->timerAction(), $thread->hotKey()]);
        self::assertEquals(self::at('2026-12-01 11:00'), $thread->keyRefreshUntil());
        self::assertThrown(InvalidForum::class, 'thread identifier', static fn () => $thread->mergeInto('bad'));
    }

    public function testTheEntryOfAThreadAndOfAPost(): void
    {
        $thread = new Thread(self::T1, 'general', 'ana', 'A thread', null, 'Text.', [], self::at('2026-12-01 10:00'));
        $thread->countVotes(3);
        $thread->countReplies(1, self::at('2026-12-01 12:00'));

        $entry = $thread->entry();

        self::assertSame([self::T1, 3, 0], [$entry->id, $entry->upvotes, $entry->downvotes]);
        self::assertEquals(self::at('2026-12-01 10:00'), $entry->publishedAt);
        self::assertEquals(self::at('2026-12-01 12:00'), $entry->lastActivityAt);

        $post = new Post(self::P1, self::T1, 'bob', 'Reply.', null, self::at('2026-12-01 11:00'));
        $post->countVotes(2);

        $postEntry = $post->entry();
        self::assertSame([self::P1, 2, 0, null], [$postEntry->id, $postEntry->upvotes, $postEntry->downvotes, $postEntry->lastActivityAt]);
        self::assertEquals(self::at('2026-12-01 11:00'), $postEntry->publishedAt);
    }

    public function testAPost(): void
    {
        $post = new Post(self::P1, self::T1, 'bob', ' Reply. ', '01JKP00000000000000000000B', self::at('2026-12-01 11:00'));

        self::assertSame([self::P1, self::T1, 'bob', 'Reply.', '01JKP00000000000000000000B', 0, Visibility::Visible, false, null], [$post->id(), $post->threadId(), $post->author(), $post->body(), $post->parentId(), $post->upvotes(), $post->visibility(), $post->isHidden(), $post->editedAt()]);
        self::assertEquals(self::at('2026-12-01 11:00'), $post->createdAt());

        $post->revise('Revised.', 'mod', self::at('2026-12-01 12:00'));
        $post->moveTo('01JKT00000000000000000000B');
        $post->countVotes(-3);
        $post->show(Visibility::Hidden);
        self::assertSame(['Revised.', '01JKT00000000000000000000B', 0, true], [$post->body(), $post->threadId(), $post->upvotes(), $post->isHidden()]);
        self::assertEquals(self::at('2026-12-01 12:00'), $post->editedAt());
        self::assertFalse($post->revise(' Revised. ', 'bob', self::at('2026-12-01 13:00')));
        self::assertTrue($post->revise('Quiet.', 'bob', self::at('2026-12-01 13:00'), true));
        self::assertEquals([self::at('2026-12-01 12:00'), 'mod'], [$post->editedAt(), $post->editedBy()]);
        self::assertFalse($post->forget('ana', 'ghost'));
        self::assertSame('mod', $post->versionAuthor());
        self::assertFalse($post->forget('mod', 'ghost'));
        self::assertSame(['bob', 'ghost'], [$post->author(), $post->editedBy()]);
        self::assertTrue($post->forget('bob', 'ghost'));
        self::assertSame('ghost', $post->author());
        self::assertThrown(InvalidForum::class, 'post identifier', static fn (): Post => new Post(self::P1, self::T1, 'bob', 'Reply.', 'bad', self::at('2026-12-01')));
        self::assertThrown(InvalidForum::class, 'A body is not empty.', static fn (): bool => $post->revise(' ', 'mod', self::at('2026-12-01')));
    }

    public function testAVoteAndAReadMark(): void
    {
        $vote = new Vote(self::P1, self::T1, 'cy', self::at('2026-12-01 11:00'));
        self::assertSame([self::P1, self::T1, 'cy'], [$vote->subjectId(), $vote->threadId(), $vote->voter()]);
        self::assertEquals(self::at('2026-12-01 11:00'), $vote->createdAt());

        $mark = new ReadMark(self::T1, 'cy', self::at('2026-12-01 11:00'));
        $mark->readUntil(self::at('2026-12-01 10:00'));
        self::assertEquals(self::at('2026-12-01 11:00'), $mark->readAt());
        $mark->readUntil(self::at('2026-12-01 11:00:01'));
        self::assertEquals(self::at('2026-12-01 11:00:01'), $mark->readAt());
        self::assertSame([self::T1, 'cy'], [$mark->threadId(), $mark->member()]);
        self::assertThrown(InvalidForum::class, 'A member', static fn (): ReadMark => new ReadMark(self::T1, 'a@b', self::at('2026-12-01')));
        self::assertThrown(InvalidForum::class, 'A member', static fn (): Vote => new Vote(self::P1, self::T1, '', self::at('2026-12-01')));
    }

    public function testAVersionKeepsTheTextWithItsAuthorAndItsDate(): void
    {
        $post = new Post(self::P1, self::T1, 'bob', 'Reply.', null, self::at('2026-12-01 11:00'));
        self::assertSame([self::P1, 'bob', ['body' => 'Reply.', 'editedAt' => null]], [$post->versionSubjectId(), $post->versionAuthor(), $post->versionedState()]);

        $post->revise('Revised.', 'mod', new DateTimeImmutable('2026-12-01 07:00:00 -05:00'));
        self::assertSame(['mod', ['body' => 'Revised.', 'editedAt' => '2026-12-01T12:00:00+00:00']], [$post->versionAuthor(), $post->versionedState()]);
        $post->applyVersionedState(['body' => 'Reply.']);
        self::assertSame('Reply.', $post->body());
        $post->applyVersionedState([]);
        self::assertSame('Reply.', $post->body());

        $thread = new Thread(self::T1, 'general', 'ana', 'A thread', 'https://example.org/', 'Text.', ['help'], self::at('2026-12-01 10:00'));
        $state = ['title' => 'A thread', 'link' => 'https://example.org/', 'body' => 'Text.', 'editedAt' => null];
        self::assertSame([self::T1, 'ana', $state], [$thread->versionSubjectId(), $thread->versionAuthor(), $thread->versionedState()]);

        $thread->revise('Other', null, 'Other.', ['help'], 'mod', new DateTimeImmutable('2026-12-01 07:00:00 -05:00'));
        self::assertSame(['mod', '2026-12-01T12:00:00+00:00'], [$thread->versionAuthor(), $thread->versionedState()['editedAt']]);
        self::assertFalse($thread->forget('mod', 'ghost'));
        self::assertSame(['ana', 'ghost'], [$thread->author(), $thread->editedBy()]);
        $thread->applyVersionedState($state);
        self::assertSame(['A thread', 'https://example.org/', 'Text.', ['help']], [$thread->title(), $thread->link(), $thread->body(), $thread->tags()]);
        $thread->applyVersionedState(['body' => 'Only text.']);
        self::assertSame(['A thread', null, 'Only text.'], [$thread->title(), $thread->link(), $thread->body()]);
    }

    public function testAFormerTextReadsAVersion(): void
    {
        $version = new RecordVersion(Thread::TABLE, self::T1, 3, ['title' => 'T', 'link' => null, 'body' => 'B', 'editedAt' => '2026-12-01T12:00:00+00:00'], self::at('2026-12-02 10:00'));
        $version->blameCreated('mod');

        self::assertEquals(new FormerText(3, 'mod', 'T', null, 'B', self::at('2026-12-01 12:00'), self::at('2026-12-02 10:00')), FormerText::of($version));
        self::assertEquals(new FormerText(1, null, null, 'https://example.org/', null, null, self::at('2026-12-02 10:00')), FormerText::of(new RecordVersion(Thread::TABLE, self::T1, 1, ['link' => 'https://example.org/'], self::at('2026-12-02 10:00'))));
    }
}
