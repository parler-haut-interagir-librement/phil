<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Application;

use DateTimeImmutable;
use DateTimeInterface;
use Phil\ForumBundle\Domain\Enum\TimerAction;
use Phil\ForumBundle\Domain\Event\ThreadArchived;
use Phil\ForumBundle\Domain\Event\ThreadClosed;
use Phil\ForumBundle\Domain\Event\ThreadOpened;
use Phil\ForumBundle\Domain\Exception\InvalidForum;
use Phil\ForumBundle\Domain\FormerText;
use Phil\ForumBundle\Domain\Identifier;
use Phil\ForumBundle\Domain\Model\Post;
use Phil\ForumBundle\Domain\Model\Thread;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * The work an application schedules: the timers of the threads, the archiving of inactive threads, the refreshing of
 * the stored Hot keys still decaying, and the forgetting of an erased member. Each call does a bounded batch; the
 * service holds no state between calls.
 */
final readonly class ForumMaintenance
{
    /** The most rows one batch reads. */
    public const int MAX_BATCH = 1000;

    /** The member the posts of an erased account go to by default. */
    public const string STAND_IN = 'deleted-member';

    private string $standIn;

    /**
     * @param string $standIn the member the threads and replies of an erased account are given to
     */
    public function __construct(
        private Board $board,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
        string $standIn = self::STAND_IN,
    ) {
        $this->standIn = Identifier::member($standIn);
    }

    /**
     * Applies the timers fallen due, the earliest first, and returns how many.
     */
    public function runTimers(int $limit = 500): int
    {
        $this->bound($limit);
        $now = $this->clock->now();
        $threads = $this->board->repository->dueTimers($now, $limit);

        foreach ($threads as $thread) {
            $event = match ($thread->timerAction()) {
                TimerAction::Close => $thread->isClosed() ? null : new ThreadClosed($thread->id()),
                TimerAction::Open => $thread->isClosed() ? new ThreadOpened($thread->id()) : null,
                TimerAction::Archive => new ThreadArchived($thread->id()),
                TimerAction::Unpin, null => null,
            };

            match ($thread->timerAction()) {
                TimerAction::Close => $thread->close($now),
                TimerAction::Open => $thread->open(),
                TimerAction::Archive => $thread->archive($now),
                TimerAction::Unpin => $thread->pin(false),
                null => null,
            };

            $thread->clearTimer();
            $this->board->repository->save($thread);

            if (null !== $event) {
                $this->events?->dispatch($event);
            }
        }

        return \count($threads);
    }

    /**
     * Archives the threads that went without activity for the days their forum sets, forum after forum, and returns
     * how many.
     */
    public function archiveInactive(int $limit = 500): int
    {
        $this->bound($limit);
        $now = $this->clock->now();
        $archived = 0;
        $after = null;

        while ($archived < $limit && [] !== $forums = $this->board->repository->archivingForums($after, 100)) {
            foreach ($forums as $forum) {
                $after = $forum->key();
                $before = $now->modify(\sprintf('-%d days', (int) $forum->archiveAfterDays()));

                foreach ($this->board->repository->inactive($forum->key(), $before, $limit - $archived) as $thread) {
                    $thread->archive($now);
                    $this->board->repository->save($thread);
                    $this->events?->dispatch(new ThreadArchived($thread->id()));
                    ++$archived;
                }

                if ($archived >= $limit) {
                    break;
                }
            }
        }

        return $archived;
    }

    /**
     * Computes again the Hot keys stored before they settle to zero, the oldest first, and returns how many.
     */
    public function refreshKeys(int $limit = 500): int
    {
        $this->bound($limit);
        $now = $this->clock->now();
        $threads = $this->board->repository->staleKeys($limit);

        foreach ($threads as $thread) {
            $this->board->rekey($thread, $now);
            $this->board->repository->save($thread);
        }

        return \count($threads);
    }

    /**
     * Empties the merged threads that still hold a title, a link or a text, as merges left them before 0.4, and returns
     * how many. The reply made of each opening keeps the text, unless its author deleted it since.
     */
    public function emptyMerged(int $limit = 500): int
    {
        $this->bound($limit);
        $threads = $this->board->repository->mergedWithText($limit);

        foreach ($threads as $thread) {
            $thread->mergeInto((string) $thread->mergedInto());
            $this->board->repository->save($thread);
        }

        return \count($threads);
    }

    /**
     * Forgets an erased member: their votes go, with the counts they gave, their read marks go, the former texts of
     * their threads and replies go, and those posts are given to the stand-in, as what they revised as a moderator.
     * Returns how many posts changed hands.
     */
    public function forgetMember(string $member): int
    {
        $member = Identifier::member($member);
        $now = $this->clock->now();

        while ([] !== $votes = $this->board->repository->votesBy($member, self::MAX_BATCH)) {
            $this->board->repository->removeVotes($votes);

            foreach ($votes as $vote) {
                $post = $this->board->repository->findPost($vote->subjectId());

                if ($post instanceof Post) {
                    $post->countVotes($this->board->repository->countVotes($post->id()));
                    $this->board->repository->savePost($post);
                }

                $thread = $this->board->repository->find($vote->threadId());

                if ($thread instanceof Thread && null === $thread->mergedInto()) {
                    $this->board->recount($thread, $now);
                    $this->board->repository->save($thread);
                }
            }
        }

        $this->board->repository->removeReadMarksOf($member);

        return $this->board->repository->reassign($member, $this->standIn);
    }

    /**
     * What an access request gives a member: their threads and replies, hidden ones included, with their former texts.
     * A former text says whether the member wrote it, never which moderator did.
     *
     * @return array{threads: list<array<string, mixed>>, replies: list<array<string, mixed>>}
     */
    public function exportMember(string $member): array
    {
        $member = Identifier::member($member);
        $export = ['threads' => [], 'replies' => []];

        foreach ($this->board->repository->writtenBy($member) as [$post, $formerTexts]) {
            // What is left of a merged thread; its opening is among the replies.
            if ($post instanceof Thread && null !== $post->mergedInto() && '' === $post->title()) {
                continue;
            }

            $text = $post instanceof Thread
                ? ['title' => $post->title(), 'link' => $post->link(), 'body' => $post->body()]
                : ['body' => $post->body()];
            $export[$post instanceof Thread ? 'threads' : 'replies'][] = [
                'id' => $post->id(),
                ...$text,
                'created_at' => $this->time($post->createdAt()),
                'edited_at' => $this->time($post->editedAt()),
                'former_texts' => array_map(fn (FormerText $former): array => [
                    ...array_filter(['title' => $former->title, 'link' => $former->link, 'body' => $former->body], is_string(...)),
                    'written_by_member' => $former->author === $member,
                    'written_at' => $this->time($former->writtenAt ?? $post->createdAt()),
                    'replaced_at' => $this->time($former->replacedAt),
                ], $formerTexts),
            ];
        }

        return $export;
    }

    private function time(?DateTimeImmutable $moment): ?string
    {
        return $moment?->format(DateTimeInterface::ATOM);
    }

    private function bound(int $limit): void
    {
        if ($limit < 1 || $limit > self::MAX_BATCH) {
            throw InvalidForum::because(\sprintf('A batch handles 1 to %d rows.', self::MAX_BATCH));
        }
    }
}
