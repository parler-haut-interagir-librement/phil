<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Application;

use DateTimeImmutable;
use Phil\ForumBundle\Domain\Identifier;
use Phil\ForumBundle\Domain\Model\ReadMark;
use Phil\ForumBundle\Domain\Model\Thread;
use Psr\Clock\ClockInterface;

/**
 * What a member has not read since their last visit: one mark per member and thread, moved forward as they read,
 * never one per post. The service holds no state between calls.
 */
final readonly class ReadMarks
{
    public function __construct(
        private Board $board,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Marks the thread read until an instant — the latest post the member saw —, or until now.
     */
    public function markRead(string $threadId, string $member, ?DateTimeImmutable $until = null): void
    {
        $thread = $this->board->thread($threadId);
        $member = Identifier::member($member);
        $now = $this->clock->now();
        $until = !$until instanceof DateTimeImmutable || $until > $now ? $now : $until;
        $mark = $this->board->repository->readMark($thread->id(), $member);

        if (!$mark instanceof ReadMark) {
            $mark = new ReadMark($thread->id(), $member, $until);
        } else {
            $mark->readUntil($until);
        }

        $this->board->repository->saveReadMark($mark);
    }

    /**
     * Which of the threads have activity the member has not read: never read, or with something newer than the mark.
     *
     * @param list<Thread> $threads
     *
     * @return list<string>
     */
    public function unread(string $member, array $threads): array
    {
        $marks = $this->board->repository->readMarksAmong(Identifier::member($member), array_map(static fn (Thread $thread): string => $thread->id(), $threads));
        $unread = [];

        foreach ($threads as $thread) {
            $mark = $marks[$thread->id()] ?? null;

            if (null === $mark || $thread->lastActivityAt() > $mark) {
                $unread[] = $thread->id();
            }
        }

        return $unread;
    }

    /**
     * How many replies came after the member's mark: every reply of a thread never read.
     */
    public function unreadCount(string $threadId, string $member): int
    {
        $thread = $this->board->thread($threadId);
        $mark = $this->board->repository->readMark($thread->id(), Identifier::member($member));

        return $mark instanceof ReadMark ? $this->board->repository->countRepliesAfter($thread->id(), $mark->readAt()) : $thread->replyCount();
    }

    /**
     * The first reply after the member's mark, to open the thread where they stopped; null when they read it all or
     * never opened it.
     */
    public function firstUnread(string $threadId, string $member): ?string
    {
        $thread = $this->board->thread($threadId);
        $mark = $this->board->repository->readMark($thread->id(), Identifier::member($member));

        return $mark instanceof ReadMark ? $this->board->repository->firstReplyAfter($thread->id(), $mark->readAt())?->id() : null;
    }
}
