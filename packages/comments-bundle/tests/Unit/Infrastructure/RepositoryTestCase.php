<?php

declare(strict_types=1);

namespace Phil\CommentsBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use LogicException;
use Phil\CommentsBundle\Domain\Exception\SuggestionDecided;
use Phil\CommentsBundle\Domain\Model\Comment;
use Phil\CommentsBundle\Domain\Model\Thread;
use Phil\CommentsBundle\Domain\Repository\CommentRepository;
use Phil\CommentsBundle\Domain\Repository\ThreadRepository;
use Phil\CommentsBundle\Domain\Status\SuggestionState;
use Phil\CommentsBundle\Domain\Status\ThreadStatus;
use Phil\CommentsBundle\Domain\ValueObject\Anchor;
use Phil\CommentsBundle\Domain\ValueObject\FormerText;
use Phil\Resource\ResourceReference;
use PHPUnit\Framework\TestCase;

/**
 * What every store of threads and comments does.
 */
abstract class RepositoryTestCase extends TestCase
{
    /**
     * @return array{ThreadRepository, CommentRepository}
     */
    abstract protected function stores(): array;

    public function testThreadsAreKeptChangedAndRemoved(): void
    {
        [$threads] = $this->stores();
        $late = $this->thread('t2', 'page:1', '2026-11-06 10:00:05');
        $early = $this->thread('t3', 'page:1', '2026-11-06 10:00:00');
        $tied = $this->thread('t1', 'page:1', '2026-11-06 10:00:05');
        $other = $this->thread('t4', 'page:2', '2026-11-06 09:00:00');

        foreach ([$late, $early, $tied, $other] as $thread) {
            $threads->save($thread);
        }

        self::assertSame(['t3', 't1', 't2'], array_map(static fn (Thread $thread): string => $thread->id, $threads->ofSubject(ResourceReference::of('page', '1'))));
        self::assertSame([], $threads->ofSubject(ResourceReference::of('page', '9')));

        $late->resolve(ResourceReference::of('user', 'bob'), new DateTimeImmutable('2026-11-06 11:00:00 UTC'));
        $late->moveTo(Anchor::of('b2', 'caption', 3, 'dog', 'p', 's'));
        $late->detach();

        $threads->save($late);
        $found = $this->reread($threads, 't2');

        self::assertSame(['page:1', 'user:ada', ThreadStatus::Resolved, 'user:bob', '2026-11-06 11:00:00', true, 'dog?', SuggestionState::Pending], [$found->subject()->toString(), $found->author()->toString(), $found->status(), $found->resolvedBy()?->toString(), $found->resolvedAt()?->format('Y-m-d H:i:s'), $found->isDetached(), $found->suggestion()?->text, $found->suggestion()?->state]);
        self::assertSame(['block' => 'b2', 'field' => 'caption', 'start' => 3, 'end' => 6, 'quote' => 'dog', 'prefix' => 'p', 'suffix' => 's'], $found->anchor()?->toArray());
        self::assertSame('2026-11-06 10:00:05', $found->createdAt()->format('Y-m-d H:i:s'));

        $threads->remove($found);
        self::assertNull($threads->get('t2'));
        self::assertNull($threads->get('t9'));
    }

    public function testADecisionIsKeptOnlyOnAPendingSuggestion(): void
    {
        [$threads] = $this->stores();
        $threads->save($this->thread('t1', 'page:1', '2026-11-06 10:00:00'));
        $threads->save($this->thread('t2', 'page:1', '2026-11-06 10:00:00'));
        $threads->save(Thread::open('t3', ResourceReference::of('page', '1'), null, ResourceReference::of('user', 'ada'), new DateTimeImmutable('2026-11-06 10:00:00 UTC')));

        $read = $this->reread($threads, 't1');
        $read->accept(ResourceReference::of('user', 'bob'), new DateTimeImmutable('2026-11-06 11:00:00 UTC'));

        $threads->decide($read);
        $found = $this->reread($threads, 't1');
        self::assertSame([SuggestionState::Accepted, ThreadStatus::Resolved, 'user:bob'], [$found->suggestion()?->state, $found->status(), $found->resolvedBy()?->toString()]);

        $refused = [
            't1' => $found,
            't3' => $this->reread($threads, 't3'),
            't4' => $this->thread('t4', 'page:1', '2026-11-06 10:00:00'),
        ];
        $removed = $this->reread($threads, 't2');
        $threads->remove($removed);
        $refused['t2'] = $removed;

        foreach ($refused as $id => $thread) {
            try {
                $threads->decide($thread);
                self::fail($id.': only a pending suggestion is decided');
            } catch (SuggestionDecided $suggestionDecided) {
                self::assertSame(\sprintf('The suggestion of the thread "%s" was decided meanwhile.', $id), $suggestionDecided->getMessage());
            }
        }

        self::assertSame(SuggestionState::Accepted, $this->reread($threads, 't1')->suggestion()?->state);
        self::assertNull($threads->get('t2'));
        self::assertNull($threads->get('t4'));
    }

    public function testAThreadOnTheWholePageIsKept(): void
    {
        [$threads] = $this->stores();
        $threads->save(Thread::open('p1', ResourceReference::of('page', '1'), null, ResourceReference::of('user', 'ada'), new DateTimeImmutable('2026-11-06 10:00:00 UTC')));
        $found = $this->reread($threads, 'p1');

        self::assertSame([null, true, false, null], [$found->anchor(), $found->isOnPage(), $found->isDetached(), $found->suggestion()]);
    }

    public function testCommentsAreKeptChangedAndRemoved(): void
    {
        [$threads, $comments] = $this->stores();
        $one = $this->thread('t1', 'page:1', '2026-11-06 10:00:00');
        $two = $this->thread('t2', 'page:1', '2026-11-06 10:00:00');
        $threads->save($one);
        $threads->save($two);

        foreach ([['c2', $one, '10:00:05'], ['c3', $one, '10:00:00'], ['c1', $one, '10:00:05'], ['c4', $two, '10:00:01'], ['c5', $this->thread('t9', 'page:1', '2026-11-06 10:00:00'), '10:00:00']] as [$id, $thread, $at]) {
            $comments->save(Comment::write($id, $thread, ResourceReference::of('user', 'bob'), 'Body '.$id, new DateTimeImmutable('2026-11-06 '.$at.' UTC')));
        }

        self::assertSame(['c3', 'c1', 'c2'], array_map(static fn (Comment $comment): string => $comment->id, $comments->ofThreads(['t1'])));
        self::assertSame(['c3', 'c4', 'c1', 'c2'], array_map(static fn (Comment $comment): string => $comment->id, $comments->ofThreads(['t1', 't2'])));
        self::assertSame([], $comments->ofThreads([]));

        $edited = $comments->get('c1');
        self::assertInstanceOf(Comment::class, $edited);
        $edited->edit('Changed', $edited->author(), new DateTimeImmutable('2026-11-06 12:00:00 UTC'));
        $comments->save($edited);
        $found = $this->rereadComment($comments, 'c1');

        self::assertSame(['t1', 'user:bob', 'Changed', '2026-11-06 10:00:05', '2026-11-06 12:00:00'], [$found->thread, $found->author()->toString(), $found->body(), $found->createdAt()->format('Y-m-d H:i:s'), $found->editedAt()?->format('Y-m-d H:i:s')]);

        $comments->remove($found);
        self::assertNull($comments->get('c1'));
        self::assertSame(['c3', 'c2'], array_map(static fn (Comment $comment): string => $comment->id, $comments->ofThreads(['t1'])));
    }

    /**
     * The thread as the store gives it back, read again from storage when the store has one.
     */
    protected function reread(ThreadRepository $threads, string $id): Thread
    {
        return $threads->get($id) ?? throw new LogicException($id);
    }

    protected function rereadComment(CommentRepository $comments, string $id): Comment
    {
        return $comments->get($id) ?? throw new LogicException($id);
    }

    private function thread(string $id, string $subject, string $at): Thread
    {
        return Thread::open($id, ResourceReference::fromString($subject), Anchor::of('b1', 'text', 0, 'cat'), ResourceReference::of('user', 'ada'), new DateTimeImmutable($at.' UTC'), 'dog?');
    }

    public function testAnEditKeepsTheTextItReplacesWhenAsked(): void
    {
        [$threads, $comments] = $this->stores();
        $comment = $this->written($threads, $comments, 'c1', 'bob');

        foreach ([['Two', 'ada', '11:00', true], ['Three', 'bob', '12:00', true], ['Four', 'bob', '13:00', false], ['Four', 'bob', '14:00', true]] as [$body, $by, $at, $keep]) {
            self::assertTrue($comments->edit($comment, static fn (): bool => $comment->edit($body, ResourceReference::of('user', $by), new DateTimeImmutable('2026-11-06 '.$at.' UTC'), !$keep) && $keep));
        }

        $comment = $this->rereadComment($comments, 'c1');
        self::assertSame(['Four', 'user:bob', 3], [$comment->body(), $comment->editedBy()?->toString(), $comment->versionNumber()]);
        self::assertSame(
            [[2, 'user:ada', 'Two', '11:00'], [1, 'user:bob', 'One', null]],
            array_map(static fn (FormerText $text): array => [$text->number, $text->author?->toString(), $text->body, $text->writtenAt?->format('H:i')], $comments->formerTexts($comment, 9)),
        );
        self::assertSame([[2], [2]], [array_column($comments->formerTexts($comment, 1), 'number'), array_column($comments->formerTexts($comment, 0), 'number')]);
        self::assertGreaterThan($comment->createdAt(), $comments->formerTexts($comment, 1)[0]->replacedAt);

        $comments->remove($comment);
        self::assertSame([], $comments->formerTexts($comment, 9));
        self::assertFalse($comments->edit($comment, static fn (): bool => self::fail('Nothing is left to change.')));
    }

    public function testWhatAMemberWroteAndItsHandingOver(): void
    {
        [$threads, $comments] = $this->stores();
        [$bob, $ada, $ghost] = array_map(static fn (string $id): ResourceReference => ResourceReference::of('user', $id), ['bob', 'ada', 'ghost']);
        $ofBob = $this->written($threads, $comments, 'c1', 'bob');
        $ofAda = $this->written($threads, $comments, 'c2', 'ada');
        $this->written($threads, $comments, 'c0', 'bob', '10:30');
        $this->written($threads, $comments, 'c3', 'bob');
        $threads->get('t-c2')?->resolve($bob, new DateTimeImmutable('2026-11-06 12:00 UTC'));

        foreach ([[$ofBob, $bob], [$ofAda, $bob], [$ofAda, $ada]] as $index => [$comment, $by]) {
            $comments->edit($comment, static fn (): bool => $comment->edit('Edit '.$index, $by, new DateTimeImmutable('2026-11-06 11:00 UTC')));
        }

        self::assertSame([['c1', ['One']], ['c3', []], ['c0', []]], array_map(static fn (array $written): array => [$written[0]->id, array_column($written[1], 'body')], $comments->by($bob)));
        self::assertSame(['t-c1', 't-c3', 't-c0'], array_map(static fn (Thread $thread): string => $thread->id, $threads->by($bob)));

        self::assertSame([3, 3], [$comments->reassign($bob, $ghost), $threads->reassign($bob, $ghost)]);
        self::assertSame([[], []], [$comments->by($bob), $threads->by($bob)]);
        self::assertSame([[], [], []], array_column($comments->by($ghost), 1));
        self::assertSame(['user:ghost', 'user:ada'], array_map(static fn (FormerText $text): ?string => $text->author?->toString(), $comments->formerTexts($this->rereadComment($comments, 'c2'), 9)));
        self::assertSame(['user:ghost', 'user:ghost', 'user:ghost'], [$this->rereadComment($comments, 'c1')->editedBy()?->toString(), $this->reread($threads, 't-c1')->author()->toString(), $this->reread($threads, 't-c2')->resolvedBy()?->toString()]);
        self::assertSame([0, 0], [$comments->reassign($bob, $ghost), $threads->reassign($bob, $ghost)]);
    }

    private function written(ThreadRepository $threads, CommentRepository $comments, string $id, string $author, string $time = '10:00'): Comment
    {
        $member = ResourceReference::of('user', $author);
        $at = new DateTimeImmutable('2026-11-06 '.$time.' UTC');
        $thread = Thread::open('t-'.$id, ResourceReference::of('page', $id), null, $member, $at);
        $threads->save($thread);
        $comment = Comment::write($id, $thread, $member, 'One', $at);
        $comments->save($comment);

        return $comment;
    }
}
