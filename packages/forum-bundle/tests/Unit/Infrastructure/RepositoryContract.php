<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\ForumBundle\Domain\Contract\ForumRepositoryInterface;
use Phil\ForumBundle\Domain\Enum\ThreadSort;
use Phil\ForumBundle\Domain\Enum\TimerAction;
use Phil\ForumBundle\Domain\Enum\Visibility;
use Phil\ForumBundle\Domain\Exception\PostNotFound;
use Phil\ForumBundle\Domain\Exception\ThreadNotFound;
use Phil\ForumBundle\Domain\FormerText;
use Phil\ForumBundle\Domain\Model\Forum;
use Phil\ForumBundle\Domain\Model\Post;
use Phil\ForumBundle\Domain\Model\ReadMark;
use Phil\ForumBundle\Domain\Model\Thread;
use Phil\ForumBundle\Domain\Model\Vote;
use Phil\ForumBundle\Tests\Unit\Fixture\MergedBefore;
use PHPUnit\Framework\TestCase;

/**
 * What every repository does, whatever keeps the rows.
 */
abstract class RepositoryContract extends TestCase
{
    protected const string T1 = '01JKT00000000000000000000A';

    protected const string T2 = '01JKT00000000000000000000B';

    protected const string T3 = '01JKT00000000000000000000C';

    protected const string P1 = '01JKP00000000000000000000A';

    protected const string P2 = '01JKP00000000000000000000B';

    protected const string P3 = '01JKP00000000000000000000C';

    abstract protected function store(): ForumRepositoryInterface;

    /** Forgets the objects loaded, so that the next reads come from the store. */
    abstract protected function refresh(): void;

    protected function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable($time.' UTC');
    }

    protected function forum(string $key, ?string $parent = null, string $title = ''): Forum
    {
        $forum = new Forum($key, '' === $title ? ucfirst($key) : $title, $parent);
        $this->store()->saveForum($forum);

        return $forum;
    }

    protected function thread(string $id, string $at, string $forum = 'general', string $author = 'ana'): Thread
    {
        $thread = new Thread($id, $forum, $author, 'A thread of '.$at, null, 'Text.', [], $this->at($at));
        $this->store()->save($thread);

        return $thread;
    }

    protected function post(string $id, string $threadId, string $at, string $author = 'bob'): Post
    {
        $post = new Post($id, $threadId, $author, 'A reply.', null, $this->at($at));
        $this->store()->savePost($post);

        return $post;
    }

    /**
     * @param list<Thread|Post|Forum> $rows
     *
     * @return list<string>
     */
    protected static function ids(array $rows): array
    {
        return array_map(static fn (Thread|Post|Forum $row): string => $row instanceof Forum ? $row->key() : $row->id(), $rows);
    }

    public function testForumsAreKeptAndArranged(): void
    {
        $forum = $this->forum('general');
        $forum->rename('General talk', 'About anything.');
        $forum->offerTags(['help', 'news'], true);
        $forum->slowDown(30);
        $forum->archiveAfter(60);
        $this->store()->saveForum($forum);
        $this->forum('course', null, 'Course');
        $this->forum('course/b', 'course', 'Same');
        $this->forum('course/a', 'course', 'Same');
        $this->forum('course/c', 'course', 'Another');
        $this->refresh();

        $found = $this->store()->findForum('general');
        self::assertInstanceOf(Forum::class, $found);
        self::assertSame(['General talk', 'About anything.', ['help', 'news'], true, 30, 60, null], [$found->title(), $found->description(), $found->tags(), $found->requiresTag(), $found->slowMode(), $found->archiveAfterDays(), $found->parent()]);
        self::assertSame(['course', 'general'], self::ids($this->store()->childrenOf(null, 10)));
        self::assertSame(['course/c', 'course/a', 'course/b'], self::ids($this->store()->childrenOf('course', 10)));
        self::assertSame(['course/c'], self::ids($this->store()->childrenOf('course', 1)));
        self::assertSame(['general'], self::ids($this->store()->archivingForums(null, 10)));
        self::assertSame([], $this->store()->archivingForums('general', 10));
        self::assertNull($this->store()->findForum('nowhere'));

        $this->store()->removeForum($this->store()->findForum('course/c') ?? self::fail());
        $this->refresh();
        self::assertNull($this->store()->findForum('course/c'));
    }

    public function testArchivingForumsPageByKey(): void
    {
        foreach (['c', 'a', 'b'] as $key) {
            $this->forum($key)->archiveAfter(1);
            $this->store()->saveForum($this->store()->findForum($key) ?? self::fail());
        }

        $this->forum('d');

        self::assertSame(['a', 'b'], self::ids($this->store()->archivingForums(null, 2)));
        self::assertSame(['c'], self::ids($this->store()->archivingForums('b', 2)));
    }

    public function testAThreadIsKeptAndFound(): void
    {
        $thread = new Thread(self::T1, 'general', 'ana', 'A full thread', 'https://example.org/', 'Text.', ['help'], $this->at('2026-12-01 10:00'));
        $thread->countReplies(4, $this->at('2026-12-01 11:00'));
        $thread->countVotes(3);
        $thread->pin(true);
        $thread->close($this->at('2026-12-01 12:00'));
        $thread->show(Visibility::Hidden);
        $thread->slowDown(45);
        $thread->schedule(TimerAction::Open, $this->at('2026-12-05 10:00'));
        $thread->rekey(1.5, $this->at('2026-12-01 12:00'), $this->at('2026-12-20 00:00'));
        $thread->revise('A full thread', 'https://example.org/', 'Text, revised.', ['help'], 'ana', $this->at('2026-12-01 13:00'));
        $this->store()->save($thread);
        $this->refresh();

        $found = $this->store()->find(self::T1);
        self::assertInstanceOf(Thread::class, $found);
        self::assertSame(
            ['general', 'ana', 'A full thread', 'https://example.org/', 'Text, revised.', ['help'], 4, 3, true, true, true, 45, TimerAction::Open, null, 1.5],
            [$found->forum(), $found->author(), $found->title(), $found->link(), $found->body(), $found->tags(), $found->replyCount(), $found->upvotes(), $found->isPinned(), $found->isClosed(), $found->isHidden(), $found->slowMode(), $found->timerAction(), $found->mergedInto(), $found->hotKey()],
        );
        self::assertSame(
            ['2026-12-01 10:00', '2026-12-01 11:00', '2026-12-01 12:00', '2026-12-05 10:00', '2026-12-01 12:00', '2026-12-20 00:00', '2026-12-01 13:00'],
            array_map(static fn (?DateTimeImmutable $at): string => $at?->format('Y-m-d H:i') ?? '-', [$found->createdAt(), $found->lastActivityAt(), $found->closedAt(), $found->timerAt(), $found->keyRefreshedAt(), $found->keyRefreshUntil(), $found->editedAt()]),
        );
        self::assertNull($this->store()->find(self::T2));
    }

    public function testTheListingsOfAForum(): void
    {
        $old = $this->thread(self::T1, '2026-12-01 10:00');
        $old->countReplies(1, $this->at('2026-12-01 15:00'));
        $old->countVotes(1);
        $old->rekey(1.0, $this->at('2026-12-01 15:00'), $this->at('2026-12-02 15:00'));
        $this->store()->save($old);
        $voted = $this->thread(self::T2, '2026-12-01 11:00');
        $voted->countVotes(5);
        $voted->rekey(3.0, $this->at('2026-12-01 15:00'), $this->at('2026-12-02 15:00'));
        $this->store()->save($voted);
        $this->thread(self::T3, '2026-12-01 12:00');
        $this->thread('01JKT00000000000000000000D', '2026-12-01 13:00', 'course');
        $this->refresh();

        self::assertSame([self::T1, self::T3, self::T2], self::ids($this->store()->list('general', ThreadSort::Latest, false, false, 10, 0)));
        self::assertSame([self::T3, self::T2, self::T1], self::ids($this->store()->list('general', ThreadSort::New, false, false, 10, 0)));
        self::assertSame([self::T2, self::T1, self::T3], self::ids($this->store()->list('general', ThreadSort::Top, false, false, 10, 0)));
        self::assertSame([self::T2, self::T1, self::T3], self::ids($this->store()->list('general', ThreadSort::Hot, false, false, 10, 0)));
        self::assertSame([self::T2], self::ids($this->store()->list('general', ThreadSort::New, false, false, 1, 1)));
        self::assertSame(3, $this->store()->countThreadsIn('general'));

        $new = $this->store()->find(self::T3) ?? self::fail();
        $new->pin(true);
        $new->show(Visibility::Hidden);
        $this->store()->save($new);
        $archived = $this->store()->find(self::T1) ?? self::fail();
        $archived->archive($this->at('2026-12-02 10:00'));
        $this->store()->save($archived);
        $merged = $this->store()->find(self::T2) ?? self::fail();
        $merged->mergeInto(self::T1);
        $this->store()->save($merged);
        $this->refresh();

        self::assertSame([], self::ids($this->store()->list('general', ThreadSort::Latest, false, false, 10, 0)));
        self::assertSame([self::T3], self::ids($this->store()->list('general', ThreadSort::Latest, true, false, 10, 0)));
        self::assertSame([self::T1], self::ids($this->store()->list('general', ThreadSort::Latest, false, true, 10, 0)));
        self::assertSame([self::T3, self::T1], self::ids($this->store()->list('general', ThreadSort::Latest, true, true, 10, 0)));
        self::assertSame(3, $this->store()->countThreadsIn('general'));
    }

    public function testTheMergedThreadsThatStillHoldAText(): void
    {
        $others = ['01JKT00000000000000000000D', '01JKT00000000000000000000E'];
        $this->thread(self::T1, '2026-12-01 10:00');
        $this->store()->save(MergedBefore::of($this->thread(self::T3, '2026-12-01 11:00'), self::T1, 'A title'));
        $this->store()->save(MergedBefore::of($this->thread(self::T2, '2026-12-01 12:00'), self::T1, body: 'A text'));
        $this->store()->save(MergedBefore::of($this->thread($others[0], '2026-12-01 13:00'), self::T1, link: 'https://example.org/'));
        $this->store()->save(MergedBefore::of($this->thread($others[1], '2026-12-01 14:00'), self::T1));
        $this->refresh();

        self::assertSame([self::T2, self::T3, $others[0]], self::ids($this->store()->mergedWithText(10)));
        self::assertSame([self::T2, self::T3], self::ids($this->store()->mergedWithText(2)));
    }

    public function testTimersInactivityAndKeys(): void
    {
        $due = $this->thread(self::T1, '2026-12-01 10:00');
        $due->schedule(TimerAction::Close, $this->at('2026-12-02 10:00'));
        $due->rekey(1.0, $this->at('2026-12-01 10:00'), $this->at('2026-12-03 10:00'));
        $this->store()->save($due);
        $sooner = $this->thread(self::T2, '2026-12-01 11:00');
        $sooner->schedule(TimerAction::Unpin, $this->at('2026-12-02 09:00'));
        $this->store()->save($sooner);
        $later = $this->thread(self::T3, '2026-12-01 12:00');
        $later->schedule(TimerAction::Archive, $this->at('2026-12-02 10:00:01'));
        $later->rekey(1.0, $this->at('2026-11-30 10:00'), $this->at('2026-12-03 10:00'));
        $this->store()->save($later);
        $this->refresh();

        self::assertSame([self::T2, self::T1], self::ids($this->store()->dueTimers($this->at('2026-12-02 10:00'), 10)));
        self::assertSame([self::T2], self::ids($this->store()->dueTimers($this->at('2026-12-02 10:00'), 1)));
        self::assertSame([self::T3, self::T1], self::ids($this->store()->staleKeys(10)));
        self::assertSame([self::T3], self::ids($this->store()->staleKeys(1)));
        self::assertSame([self::T1, self::T2], self::ids($this->store()->inactive('general', $this->at('2026-12-01 12:00'), 10)));
        self::assertSame([self::T1], self::ids($this->store()->inactive('general', $this->at('2026-12-01 12:00'), 1)));
        self::assertSame([], $this->store()->inactive('course', $this->at('2026-12-09'), 10));

        $archived = $this->store()->find(self::T1) ?? self::fail();
        $archived->archive($this->at('2026-12-02'));
        $this->store()->save($archived);
        $merged = $this->store()->find(self::T2) ?? self::fail();
        $merged->mergeInto(self::T3);
        $this->store()->save($merged);
        $this->refresh();

        self::assertSame([self::T3], self::ids($this->store()->inactive('general', $this->at('2026-12-09'), 10)));
    }

    public function testCountingByAuthorSinceAnInstant(): void
    {
        $this->thread(self::T1, '2026-12-01 10:00');
        $this->thread(self::T2, '2026-12-02 10:00');
        $this->thread(self::T3, '2026-12-02 10:00', 'general', 'bob');
        $this->post(self::P1, self::T3, '2026-12-01 10:00', 'ana');
        $this->post(self::P2, self::T3, '2026-12-02 10:00', 'ana');

        self::assertSame(1, $this->store()->countThreadsSince('ana', $this->at('2026-12-02 10:00')));
        self::assertSame(2, $this->store()->countThreadsSince('ana', $this->at('2026-12-01 10:00')));
        self::assertSame(1, $this->store()->countRepliesSince('ana', $this->at('2026-12-02 10:00')));
        self::assertSame(0, $this->store()->countRepliesSince('ana', $this->at('2026-12-02 10:00:01')));
    }

    public function testRepliesAreKeptListedAndCounted(): void
    {
        $this->thread(self::T1, '2026-12-01 10:00');
        $first = new Post(self::P1, self::T1, 'bob', 'First.', null, $this->at('2026-12-01 11:00'));
        $first->countVotes(2);
        $first->revise('First, revised.', 'ana', $this->at('2026-12-01 11:30'));
        $this->store()->savePost($first);
        $this->store()->savePost(new Post(self::P2, self::T1, 'cy', 'Second.', self::P1, $this->at('2026-12-01 12:00')));
        $hidden = new Post(self::P3, self::T1, 'bob', 'Hidden.', null, $this->at('2026-12-01 13:00'));
        $hidden->show(Visibility::Hidden);
        $this->store()->savePost($hidden);
        $this->refresh();

        $found = $this->store()->findPost(self::P1);
        self::assertInstanceOf(Post::class, $found);
        self::assertSame([self::T1, 'bob', 'First, revised.', null, 2, false, '2026-12-01 11:30'], [$found->threadId(), $found->author(), $found->body(), $found->parentId(), $found->upvotes(), $found->isHidden(), $found->editedAt()?->format('Y-m-d H:i')]);
        self::assertSame(self::P1, $this->store()->findPost(self::P2)?->parentId());
        self::assertNull($this->store()->findPost('01JKP00000000000000000000Z'));

        self::assertSame([self::P1, self::P2], self::ids($this->store()->postsIn(self::T1, false, 10, 0)));
        self::assertSame([self::P1, self::P2, self::P3], self::ids($this->store()->postsIn(self::T1, true, 10, 0)));
        self::assertSame([self::P3, self::P2, self::P1], self::ids($this->store()->postsIn(self::T1, true, 10, 0, true)));
        self::assertSame([self::P2], self::ids($this->store()->postsIn(self::T1, true, 1, 1)));
        self::assertSame(2, $this->store()->countReplies(self::T1));
        self::assertSame('2026-12-01 12:00', $this->store()->latestReplyAt(self::T1)?->format('Y-m-d H:i'));
        self::assertNull($this->store()->latestReplyAt(self::T2));
        self::assertSame('2026-12-01 13:00', $this->store()->lastReplyBy(self::T1, 'bob')?->format('Y-m-d H:i'));
        self::assertNull($this->store()->lastReplyBy(self::T1, 'dee'));
        self::assertSame(1, $this->store()->countRepliesAfter(self::T1, $this->at('2026-12-01 11:00')));
        self::assertSame(0, $this->store()->countRepliesAfter(self::T1, $this->at('2026-12-01 12:00')));
        self::assertSame(self::P1, $this->store()->firstReplyAfter(self::T1, $this->at('2026-12-01 10:59'))?->id());
        self::assertSame(self::P2, $this->store()->firstReplyAfter(self::T1, $this->at('2026-12-01 11:00'))?->id());
        self::assertNull($this->store()->firstReplyAfter(self::T1, $this->at('2026-12-01 12:00')));
    }

    public function testRemovingAReplyTakesItsVotesUnlessKept(): void
    {
        $this->thread(self::T1, '2026-12-01 10:00');
        $first = $this->post(self::P1, self::T1, '2026-12-01 11:00');
        $second = $this->post(self::P2, self::T1, '2026-12-01 12:00');
        $this->store()->saveVote(new Vote(self::P1, self::T1, 'cy', $this->at('2026-12-01 13:00')));
        $this->store()->saveVote(new Vote(self::P2, self::T1, 'cy', $this->at('2026-12-01 13:00')));

        $this->store()->removePost($first);
        $this->store()->removePost($second, keepVotes: true);
        $this->refresh();

        self::assertNull($this->store()->findPost(self::P1));
        self::assertNull($this->store()->findPost(self::P2));
        self::assertSame(0, $this->store()->countVotes(self::P1));
        self::assertSame(1, $this->store()->countVotes(self::P2));
    }

    public function testRemovingAThreadTakesEverythingOfIt(): void
    {
        $thread = $this->thread(self::T1, '2026-12-01 10:00');
        $this->thread(self::T2, '2026-12-01 10:00');
        $this->post(self::P1, self::T1, '2026-12-01 11:00');
        $this->post(self::P2, self::T2, '2026-12-01 11:00');
        $this->store()->saveVote(new Vote(self::T1, self::T1, 'cy', $this->at('2026-12-01 13:00')));
        $this->store()->saveVote(new Vote(self::P1, self::T1, 'cy', $this->at('2026-12-01 13:00')));
        $this->store()->saveVote(new Vote(self::P2, self::T2, 'cy', $this->at('2026-12-01 13:00')));
        $this->store()->saveReadMark(new ReadMark(self::T1, 'cy', $this->at('2026-12-01 14:00')));
        $this->store()->saveReadMark(new ReadMark(self::T2, 'cy', $this->at('2026-12-01 14:00')));

        $this->store()->remove($thread);
        $this->refresh();

        self::assertNull($this->store()->find(self::T1));
        self::assertNull($this->store()->findPost(self::P1));
        self::assertSame(0, $this->store()->countVotes(self::T1) + $this->store()->countVotes(self::P1));
        self::assertNull($this->store()->readMark(self::T1, 'cy'));
        self::assertNotNull($this->store()->findPost(self::P2));
        self::assertSame(1, $this->store()->countVotes(self::P2));
        self::assertNotNull($this->store()->readMark(self::T2, 'cy'));
    }

    public function testVotes(): void
    {
        $this->thread(self::T1, '2026-12-01 10:00');
        $this->store()->saveVote(new Vote(self::T1, self::T1, 'cy', $this->at('2026-12-01 13:00')));
        $this->store()->saveVote(new Vote(self::P1, self::T1, 'cy', $this->at('2026-12-01 12:00')));
        $this->store()->saveVote(new Vote(self::P1, self::T1, 'dee', $this->at('2026-12-01 14:00')));
        $this->refresh();

        $vote = $this->store()->vote(self::P1, 'cy');
        self::assertInstanceOf(Vote::class, $vote);
        self::assertSame([self::P1, self::T1, 'cy', '2026-12-01 12:00'], [$vote->subjectId(), $vote->threadId(), $vote->voter(), $vote->createdAt()->format('Y-m-d H:i')]);
        self::assertNull($this->store()->vote(self::P1, 'ana'));
        self::assertSame(2, $this->store()->countVotes(self::P1));
        self::assertSame([self::P1, self::T1], array_map(static fn (Vote $vote): string => $vote->subjectId(), $this->store()->votesBy('cy', 10)));
        self::assertSame([self::P1], array_map(static fn (Vote $vote): string => $vote->subjectId(), $this->store()->votesBy('cy', 1)));
        self::assertSame([self::T1, self::P1], $this->store()->votedAmong('cy', [self::T1, self::P2, self::P1]));
        self::assertSame([], $this->store()->votedAmong('cy', []));

        $this->store()->removeVotes($this->store()->votesBy('cy', 10));
        $this->refresh();
        self::assertSame([], $this->store()->votesBy('cy', 10));
        self::assertSame(1, $this->store()->countVotes(self::P1));
    }

    public function testMovingRepliesAndVotes(): void
    {
        $this->thread(self::T1, '2026-12-01 10:00');
        $this->thread(self::T2, '2026-12-01 10:00');
        $this->thread(self::T3, '2026-12-01 10:00');
        $this->post(self::P1, self::T1, '2026-12-01 11:00');
        $this->post(self::P2, self::T1, '2026-12-01 12:00');
        $this->post(self::P3, self::T2, '2026-12-01 12:00');
        $this->store()->saveVote(new Vote(self::T1, self::T1, 'cy', $this->at('2026-12-01 13:00')));
        $this->store()->saveVote(new Vote(self::P1, self::T1, 'cy', $this->at('2026-12-01 13:00')));
        $this->store()->saveVote(new Vote(self::P3, self::T2, 'cy', $this->at('2026-12-01 13:00')));
        $loaded = $this->store()->findPost(self::P1);

        $this->store()->moveAll(self::T1, self::T2);

        self::assertSame(self::T2, $loaded?->threadId());
        self::assertSame(self::T2, $this->store()->vote(self::T1, 'cy')?->threadId());
        $this->refresh();
        self::assertSame([self::P1, self::P2, self::P3], self::ids($this->store()->postsIn(self::T2, true, 10, 0)));
        self::assertSame(self::T2, $this->store()->vote(self::P1, 'cy')?->threadId());
        self::assertSame(self::T2, $this->store()->vote(self::T1, 'cy')?->threadId());

        $this->store()->moveVotes([self::P1, self::P3], self::T3);
        $this->store()->moveVotes([], self::T1);
        self::assertSame(self::T3, $this->store()->vote(self::P1, 'cy')?->threadId());
        $this->refresh();
        self::assertSame(self::T3, $this->store()->vote(self::P1, 'cy')?->threadId());
        self::assertSame(self::T3, $this->store()->vote(self::P3, 'cy')?->threadId());
        self::assertSame(self::T2, $this->store()->vote(self::T1, 'cy')?->threadId());
    }

    public function testRetargetingMergedThreads(): void
    {
        foreach ([self::T1, self::T2] as $id) {
            $this->thread($id, '2026-12-01 10:00')->mergeInto(self::T3);
            $this->store()->save($this->store()->find($id) ?? self::fail());
        }

        $this->thread(self::T3, '2026-12-01 10:00');

        self::assertSame(2, $this->store()->retarget(self::T3, '01JKT00000000000000000000D'));
        self::assertSame(0, $this->store()->retarget(self::T3, '01JKT00000000000000000000D'));
        $this->refresh();
        self::assertSame('01JKT00000000000000000000D', $this->store()->find(self::T1)?->mergedInto());
        self::assertNull($this->store()->find(self::T3)?->mergedInto());
    }

    public function testReadMarks(): void
    {
        $this->thread(self::T1, '2026-12-01 10:00');
        $this->thread(self::T2, '2026-12-01 10:00');
        $mark = new ReadMark(self::T1, 'cy', $this->at('2026-12-01 12:00'));
        $mark->readUntil($this->at('2026-12-01 13:00'));
        $mark->readUntil($this->at('2026-12-01 11:00'));
        $this->store()->saveReadMark($mark);
        $this->store()->saveReadMark(new ReadMark(self::T2, 'dee', $this->at('2026-12-01 12:00')));
        $this->refresh();

        $mark = $this->store()->readMark(self::T1, 'cy');
        self::assertNotNull($mark);
        self::assertSame('2026-12-01 13:00', $mark->readAt()->format('Y-m-d H:i'));
        self::assertSame([self::T1, 'cy'], [$mark->threadId(), $mark->member()]);
        self::assertNull($this->store()->readMark(self::T2, 'cy'));
        self::assertSame([self::T1 => '2026-12-01 13:00'], array_map(static fn (DateTimeImmutable $at): string => $at->format('Y-m-d H:i'), $this->store()->readMarksAmong('cy', [self::T1, self::T2])));
        self::assertSame([], $this->store()->readMarksAmong('cy', []));
        self::assertSame(1, $this->store()->removeReadMarksOf('cy'));
        self::assertSame(0, $this->store()->removeReadMarksOf('cy'));
        $this->refresh();
        self::assertNull($this->store()->readMark(self::T1, 'cy'));
        self::assertNotNull($this->store()->readMark(self::T2, 'dee'));
    }

    public function testReassigningAnAuthor(): void
    {
        $this->thread(self::T1, '2026-12-01 10:00', 'general', 'gone');
        $this->thread(self::T2, '2026-12-01 10:00');
        $this->post(self::P1, self::T2, '2026-12-01 11:00', 'gone');
        $this->post(self::P2, self::T2, '2026-12-01 11:00', 'bob');

        self::assertSame(2, $this->store()->reassign('gone', 'ghost'));
        $this->refresh();
        self::assertSame('ghost', $this->store()->find(self::T1)?->author());
        self::assertSame('ana', $this->store()->find(self::T2)?->author());
        self::assertSame('ghost', $this->store()->findPost(self::P1)?->author());
        self::assertSame('bob', $this->store()->findPost(self::P2)?->author());
    }

    public function testTiesFallToTheIdentifier(): void
    {
        foreach ([self::T2, self::T3, self::T1] as $id) {
            $thread = $this->thread($id, '2026-12-01 10:00');
            $thread->schedule(TimerAction::Close, $this->at('2026-12-02 10:00'));
            $thread->rekey(1.0, $this->at('2026-11-30 10:00'), $this->at('2026-12-03 10:00'));
            $this->store()->save($thread);
        }

        foreach ([self::P2, self::P3, self::P1] as $id) {
            $this->post($id, self::T1, '2026-12-01 11:00');
            $this->store()->saveVote(new Vote($id, self::T1, 'cy', $this->at('2026-12-01 12:00')));
        }

        $this->refresh();

        self::assertSame([self::T1, self::T2, self::T3], self::ids($this->store()->dueTimers($this->at('2026-12-02 10:00'), 10)));
        self::assertSame([self::T1, self::T2, self::T3], self::ids($this->store()->inactive('general', $this->at('2026-12-02'), 10)));
        self::assertSame([self::T1, self::T2, self::T3], self::ids($this->store()->staleKeys(10)));
        self::assertSame([self::P1, self::P2, self::P3], self::ids($this->store()->postsIn(self::T1, false, 10, 0)));
        self::assertSame([self::P3, self::P2, self::P1], self::ids($this->store()->postsIn(self::T1, false, 10, 0, true)));
        self::assertSame([self::P1, self::P2, self::P3], array_map(static fn (Vote $vote): string => $vote->subjectId(), $this->store()->votesBy('cy', 10)));
    }

    public function testTheLatestReplyIsTheLatestWhateverTheOrderKept(): void
    {
        $this->thread(self::T1, '2026-12-01 10:00');
        $this->post(self::P3, self::T1, '2026-12-01 14:00', 'ana');
        $this->post(self::P1, self::T1, '2026-12-01 12:00', 'ana');
        $this->post(self::P2, self::T1, '2026-12-01 13:00', 'bob');
        $this->refresh();

        self::assertSame('2026-12-01 14:00', $this->store()->latestReplyAt(self::T1)?->format('Y-m-d H:i'));
        self::assertSame('2026-12-01 14:00', $this->store()->lastReplyBy(self::T1, 'ana')?->format('Y-m-d H:i'));
        self::assertSame('2026-12-01 13:00', $this->store()->lastReplyBy(self::T1, 'bob')?->format('Y-m-d H:i'));
        self::assertNull($this->store()->lastReplyBy(self::T1, 'cy'));
    }

    public function testTheFirstReplyAfterAnInstantMayBeTheLastOfTheStore(): void
    {
        $this->thread(self::T1, '2026-12-01 10:00');
        $this->post(self::P1, self::T1, '2026-12-01 11:00');
        $this->post(self::P2, self::T1, '2026-12-01 12:00');
        $this->refresh();

        self::assertSame(self::P2, $this->store()->firstReplyAfter(self::T1, $this->at('2026-12-01 11:00'))?->id());
        self::assertNull($this->store()->firstReplyAfter(self::T1, $this->at('2026-12-01 12:00')));
    }

    public function testMovingRepliesTakesTheHiddenOnes(): void
    {
        $this->thread(self::T1, '2026-12-01 10:00');
        $this->thread(self::T2, '2026-12-01 10:00');
        $hidden = new Post(self::P1, self::T1, 'bob', 'Hidden.', null, $this->at('2026-12-01 11:00'));
        $hidden->show(Visibility::Hidden);
        $this->store()->savePost($hidden);
        $this->refresh();

        $this->store()->moveAll(self::T1, self::T2);
        $this->refresh();

        self::assertSame(self::T2, $this->store()->findPost(self::P1)?->threadId());
    }

    public function testReadMarksAmongSeveralThreads(): void
    {
        $this->store()->saveReadMark(new ReadMark(self::T1, 'cy', $this->at('2026-12-01 12:00')));
        $this->store()->saveReadMark(new ReadMark(self::T2, 'cy', $this->at('2026-12-01 13:00')));
        $this->refresh();

        self::assertSame([self::T1 => '2026-12-01 12:00', self::T2 => '2026-12-01 13:00'], array_map(static fn (DateTimeImmutable $at): string => $at->format('Y-m-d H:i'), $this->store()->readMarksAmong('cy', [self::T1, self::T2, self::T3])));
    }

    public function testReassigningCountsWhatChanged(): void
    {
        $this->thread(self::T1, '2026-12-01 10:00', 'general', 'gone');
        $this->thread(self::T2, '2026-12-01 10:00', 'general', 'gone');
        $this->thread(self::T3, '2026-12-01 10:00');
        $this->post(self::P1, self::T3, '2026-12-01 11:00', 'gone');
        $this->post(self::P2, self::T3, '2026-12-01 11:00', 'gone');
        $this->post(self::P3, self::T3, '2026-12-01 11:00', 'bob');

        self::assertSame(4, $this->store()->reassign('gone', 'ghost'));
        self::assertSame(0, $this->store()->reassign('gone', 'ghost'));
    }

    public function testARevisionKeepsTheTextItReplacesWhenAsked(): void
    {
        $thread = $this->thread(self::T1, '2026-12-01 10:00');
        $post = new Post(self::P1, self::T1, 'bob', 'One.', null, $this->at('2026-12-01 10:30'));
        $this->store()->savePost($post);

        foreach ([['Two.', 'mod', '2026-12-01 11:00', true], ['Three.', 'bob', '2026-12-01 12:00', true], ['Four.', 'bob', '2026-12-01 13:00', false], ['Four.', 'bob', '2026-12-01 14:00', true]] as [$body, $by, $at, $keep]) {
            $this->store()->revise($post, fn (): bool => $post->revise($body, $by, $this->at($at), !$keep) && $keep);
        }

        $this->store()->revise($thread, fn (): bool => $thread->revise('Another title', null, 'Text.', [], 'ana', $this->at('2026-12-01 15:00')));
        $this->refresh();

        $post = $this->store()->findPost(self::P1);
        self::assertInstanceOf(Post::class, $post);
        self::assertSame(['Four.', 'bob', 3], [$post->body(), $post->editedBy(), $post->versionNumber()]);
        self::assertSame([[2, 'mod', 'Two.', '2026-12-01 11:00'], [1, 'bob', 'One.', null]], array_map(static fn (FormerText $text): array => [$text->number, $text->author, $text->body, $text->writtenAt?->format('Y-m-d H:i')], $this->store()->formerTexts($post, 50)));
        self::assertSame([[2], [2]], [array_column($this->store()->formerTexts($post, 1), 'number'), array_column($this->store()->formerTexts($post, 0), 'number')]);
        self::assertGreaterThan($post->createdAt(), $this->store()->formerTexts($post, 1)[0]->replacedAt);

        $thread = $this->store()->find(self::T1);
        self::assertInstanceOf(Thread::class, $thread);
        self::assertSame([['A thread of 2026-12-01 10:00', null, 'Text.', 'ana']], array_map(static fn (FormerText $text): array => [$text->title, $text->link, $text->body, $text->author], $this->store()->formerTexts($thread, 50)));
    }

    public function testAPostIsAnsweredBySomeoneElseOnly(): void
    {
        $thread = $this->thread(self::T1, '2026-12-01 10:00');
        $this->thread(self::T2, '2026-12-01 10:00');
        $post = new Post(self::P1, self::T1, 'ana', 'One.', null, $this->at('2026-12-01 10:30'));
        $this->store()->savePost($post);
        $this->store()->savePost(new Post(self::P2, self::T1, 'ana', 'Two.', self::P1, $this->at('2026-12-01 10:31')));
        $this->store()->savePost(new Post('01JKP00000000000000000000D', self::T2, 'bob', 'Elsewhere.', null, $this->at('2026-12-01 10:31')));
        self::assertSame([false, false], [$this->store()->isAnswered($thread), $this->store()->isAnswered($post)]);

        $this->store()->savePost(new Post(self::P3, self::T1, 'bob', 'Three.', self::P2, $this->at('2026-12-01 10:32')));
        self::assertSame([true, false], [$this->store()->isAnswered($thread), $this->store()->isAnswered($post)]);

        $this->store()->savePost(new Post('01JKP00000000000000000000E', self::T1, 'bob', 'Four.', self::P1, $this->at('2026-12-01 10:33')));
        self::assertTrue($this->store()->isAnswered($post));
    }

    public function testTheFormerTextsGoWithTheirPost(): void
    {
        [$thread, $post] = $this->revised(self::T1, self::P1);
        [$otherThread, $otherPost] = $this->revised(self::T2, self::P2);

        $this->store()->remove($thread);
        self::assertSame([[], [], 1, 1], [$this->store()->formerTexts($thread, 9), $this->store()->formerTexts($post, 9), \count($this->store()->formerTexts($otherThread, 9)), \count($this->store()->formerTexts($otherPost, 9))]);

        $this->store()->removePost($otherPost);
        self::assertSame([[], 1], [$this->store()->formerTexts($otherPost, 9), \count($this->store()->formerTexts($otherThread, 9))]);
    }

    public function testTheFormerTextsMoveToThePostThatReplacesAnother(): void
    {
        [$thread, $post] = $this->revised(self::T1, self::P1);
        $opened = new Thread(self::P1, 'general', 'bob', 'Split off', null, 'Two.', [], $this->at('2026-12-01 10:30'));
        $this->store()->save($opened);
        $this->store()->moveFormerTexts($post, $opened);
        $this->store()->removePost($post);

        $this->store()->revise($opened, fn (): bool => $opened->revise('Split off', null, 'Three.', [], 'bob', $this->at('2026-12-01 12:00')));
        $this->refresh();

        $opened = $this->store()->find(self::P1);
        self::assertInstanceOf(Thread::class, $opened);
        self::assertSame([[2, 'Two.'], [1, 'One.']], array_map(static fn (FormerText $text): array => [$text->number, $text->body], $this->store()->formerTexts($opened, 9)));
        self::assertCount(1, $this->store()->formerTexts($thread, 9));
    }

    public function testWhatAnAuthorWroteAndItsHandingOver(): void
    {
        [, $post] = $this->revised(self::T1, self::P1, 'ana');
        $other = new Post(self::P2, self::T1, 'cy', 'By cy.', null, $this->at('2026-12-01 10:40'));
        $this->store()->savePost($other);

        foreach (['By ana.', 'By cy again.'] as $index => $body) {
            $this->store()->revise($other, fn (): bool => $other->revise($body, ['ana', 'cy'][$index], $this->at('2026-12-01 11:0'.$index)));
        }

        $this->store()->revise($post, fn (): bool => $post->revise('By a moderator.', 'mod', $this->at('2026-12-01 12:00')));
        $this->store()->savePost(new Post(self::P3, self::T1, 'ana', 'Later, of a lower identifier.', null, $this->at('2026-12-01 10:50')));
        $this->store()->savePost(new Post('01JKP0000000000000000000ZA', self::T1, 'ana', 'Earlier.', null, $this->at('2026-12-01 10:20')));
        $this->store()->savePost(new Post('01JKP0000000000000000000ZB', self::T1, 'ana', 'At the same time.', null, $this->at('2026-12-01 10:20')));
        $this->refresh();

        self::assertSame(
            [[self::T1, ['A thread of 2026-12-01 10:00']], ['01JKP0000000000000000000ZA', []], ['01JKP0000000000000000000ZB', []], [self::P1, [null, null]], [self::P3, []]],
            array_map(static fn (array $written): array => [$written[0]->id(), array_column($written[1], 'title')], $this->store()->writtenBy('ana')),
        );
        self::assertSame([], $this->store()->writtenBy('Ana'));

        self::assertSame(5, $this->store()->reassign('ana', 'ghost'));
        $this->refresh();

        self::assertSame([], $this->store()->writtenBy('ana'));
        self::assertSame([[], [], [], [], []], array_column($this->store()->writtenBy('ghost'), 1));
        $other = $this->store()->findPost(self::P2);
        self::assertInstanceOf(Post::class, $other);
        self::assertSame([['ghost', 'By ana.'], ['cy', 'By cy.']], array_map(static fn (FormerText $text): array => [$text->author, $text->body], $this->store()->formerTexts($other, 9)));
        self::assertSame(0, $this->store()->reassign('mod', 'ghost'));
        $this->refresh();
        self::assertSame('ghost', $this->store()->findPost(self::P1)?->editedBy());
    }

    /**
     * A thread of `ana` and a reply of the author, each revised once.
     *
     * @return array{Thread, Post}
     */
    private function revised(string $threadId, string $postId, string $author = 'bob'): array
    {
        $thread = $this->thread($threadId, '2026-12-01 10:00');
        $post = new Post($postId, $threadId, $author, 'One.', null, $this->at('2026-12-01 10:30'));
        $this->store()->savePost($post);
        $this->store()->revise($thread, fn (): bool => $thread->revise('Another title', null, 'Text.', [], 'ana', $this->at('2026-12-01 11:00')));
        $this->store()->revise($post, fn (): bool => $post->revise('Two.', $author, $this->at('2026-12-01 11:00')));

        return [$thread, $post];
    }

    public function testAPostDeletedMeanwhileIsNotRevised(): void
    {
        $thread = $this->thread(self::T1, '2026-12-01 10:00');
        $post = new Post(self::P1, self::T1, 'bob', 'Text.', null, $this->at('2026-12-01 10:00'));
        $this->store()->savePost($post);
        $this->store()->removePost($post);
        $this->store()->remove($thread);

        foreach ([[$post, PostNotFound::class], [$thread, ThreadNotFound::class]] as [$gone, $exception]) {
            try {
                $this->store()->revise($gone, static fn (): bool => self::fail('Nothing is left to change.'));
                self::fail('A post deleted meanwhile is not found.');
            } catch (PostNotFound|ThreadNotFound $notFound) {
                self::assertInstanceOf($exception, $notFound);
            }
        }
    }
}
