<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Infrastructure\Memory;

use Closure;
use DateTimeImmutable;
use Override;
use Phil\DoctrineBehaviours\Version\RecordVersion;
use Phil\ForumBundle\Domain\Contract\ForumRepositoryInterface;
use Phil\ForumBundle\Domain\Enum\ThreadSort;
use Phil\ForumBundle\Domain\Exception\PostNotFound;
use Phil\ForumBundle\Domain\Exception\ThreadNotFound;
use Phil\ForumBundle\Domain\FormerText;
use Phil\ForumBundle\Domain\Model\Forum;
use Phil\ForumBundle\Domain\Model\Post;
use Phil\ForumBundle\Domain\Model\ReadMark;
use Phil\ForumBundle\Domain\Model\Thread;
use Phil\ForumBundle\Domain\Model\Vote;

/**
 * The forums in memory, for tests and short-lived processes: nothing outlives the object, and the listings sort what
 * they hold. Not for a worker serving several requests.
 */
final class InMemoryForumRepository implements ForumRepositoryInterface
{
    /** @var array<string, Forum> */
    private array $forums = [];

    /** @var array<string, Thread> */
    private array $threads = [];

    /** @var array<string, Post> */
    private array $posts = [];

    /** @var array<string, Vote> by subject and voter */
    private array $votes = [];

    /** @var array<string, ReadMark> by thread and member */
    private array $marks = [];

    /** @var array<string, list<FormerText>> by post, the latest first */
    private array $formerTexts = [];

    #[Override]
    public function findForum(string $key): ?Forum
    {
        return $this->forums[$key] ?? null;
    }

    #[Override]
    public function saveForum(Forum $forum): void
    {
        $this->forums[$forum->key()] = $forum;
    }

    #[Override]
    public function removeForum(Forum $forum): void
    {
        unset($this->forums[$forum->key()]);
    }

    #[Override]
    public function childrenOf(?string $parent, int $limit): array
    {
        $children = array_filter($this->forums, static fn (Forum $forum): bool => $forum->parent() === $parent);
        usort($children, static fn (Forum $a, Forum $b): int => [$a->title(), $a->key()] <=> [$b->title(), $b->key()]);

        return \array_slice($children, 0, $limit);
    }

    #[Override]
    public function archivingForums(?string $afterKey, int $limit): array
    {
        $forums = array_filter($this->forums, static fn (Forum $forum): bool => null !== $forum->archiveAfterDays() && (null === $afterKey || $forum->key() > $afterKey));
        usort($forums, static fn (Forum $a, Forum $b): int => $a->key() <=> $b->key());

        return \array_slice($forums, 0, $limit);
    }

    #[Override]
    public function countThreadsIn(string $forum): int
    {
        return \count(array_filter($this->threads, static fn (Thread $thread): bool => $thread->forum() === $forum));
    }

    #[Override]
    public function find(string $id): ?Thread
    {
        return $this->threads[$id] ?? null;
    }

    #[Override]
    public function save(Thread $thread): void
    {
        $this->threads[$thread->id()] = $thread;
    }

    #[Override]
    public function remove(Thread $thread): void
    {
        $id = $thread->id();
        unset($this->threads[$id], $this->formerTexts[$this->textsKey($thread)]);

        foreach ($this->posts as $post) {
            if ($post->threadId() === $id) {
                unset($this->formerTexts[$this->textsKey($post)]);
            }
        }

        $this->posts = array_filter($this->posts, static fn (Post $post): bool => $post->threadId() !== $id);
        $this->votes = array_filter($this->votes, static fn (Vote $vote): bool => $vote->threadId() !== $id);
        $this->marks = array_filter($this->marks, static fn (ReadMark $mark): bool => $mark->threadId() !== $id);
    }

    #[Override]
    public function list(string $forum, ThreadSort $sort, bool $withHidden, bool $withArchived, int $limit, int $offset): array
    {
        $threads = array_filter($this->threads, static fn (Thread $thread): bool => $thread->forum() === $forum
            && null === $thread->mergedInto()
            && ($withHidden || !$thread->isHidden())
            && ($withArchived || !$thread->isArchived()));
        usort($threads, static fn (Thread $a, Thread $b): int => [$b->isPinned(), self::sortKey($b, $sort), $b->createdAt(), $b->id()] <=> [$a->isPinned(), self::sortKey($a, $sort), $a->createdAt(), $a->id()]);

        return \array_slice($threads, $offset, $limit);
    }

    #[Override]
    public function dueTimers(DateTimeImmutable $now, int $limit): array
    {
        $threads = array_filter($this->threads, static fn (Thread $thread): bool => $thread->timerAt() instanceof DateTimeImmutable && $thread->timerAt() <= $now);
        usort($threads, static fn (Thread $a, Thread $b): int => [$a->timerAt(), $a->id()] <=> [$b->timerAt(), $b->id()]);

        return \array_slice($threads, 0, $limit);
    }

    #[Override]
    public function mergedWithText(int $limit): array
    {
        $threads = array_filter($this->threads, static fn (Thread $thread): bool => null !== $thread->mergedInto()
            && ('' !== $thread->title() || null !== $thread->link() || null !== $thread->body()));
        usort($threads, static fn (Thread $a, Thread $b): int => $a->id() <=> $b->id());

        return \array_slice($threads, 0, $limit);
    }

    #[Override]
    public function inactive(string $forum, DateTimeImmutable $before, int $limit): array
    {
        $threads = array_filter($this->threads, static fn (Thread $thread): bool => $thread->forum() === $forum
            && !$thread->isArchived()
            && null === $thread->mergedInto()
            && $thread->lastActivityAt() < $before);
        usort($threads, static fn (Thread $a, Thread $b): int => [$a->lastActivityAt(), $a->id()] <=> [$b->lastActivityAt(), $b->id()]);

        return \array_slice($threads, 0, $limit);
    }

    #[Override]
    public function staleKeys(int $limit): array
    {
        $threads = array_filter($this->threads, static fn (Thread $thread): bool => $thread->keyRefreshedAt() < $thread->keyRefreshUntil());
        usort($threads, static fn (Thread $a, Thread $b): int => [$a->keyRefreshedAt(), $a->id()] <=> [$b->keyRefreshedAt(), $b->id()]);

        return \array_slice($threads, 0, $limit);
    }

    #[Override]
    public function countThreadsSince(string $author, DateTimeImmutable $since): int
    {
        return \count(array_filter($this->threads, static fn (Thread $thread): bool => $thread->author() === $author && $thread->createdAt() >= $since));
    }

    #[Override]
    public function retarget(string $fromThreadId, string $toThreadId): int
    {
        $changed = 0;

        foreach ($this->threads as $thread) {
            if ($thread->mergedInto() === $fromThreadId) {
                $thread->mergeInto($toThreadId);
                ++$changed;
            }
        }

        return $changed;
    }

    #[Override]
    public function findPost(string $id): ?Post
    {
        return $this->posts[$id] ?? null;
    }

    #[Override]
    public function savePost(Post $post): void
    {
        $this->posts[$post->id()] = $post;
    }

    #[Override]
    public function removePost(Post $post, bool $keepVotes = false): void
    {
        $id = $post->id();
        unset($this->posts[$id], $this->formerTexts[$this->textsKey($post)]);

        if (!$keepVotes) {
            $this->votes = array_filter($this->votes, static fn (Vote $vote): bool => $vote->subjectId() !== $id);
        }
    }

    #[Override]
    public function postsIn(string $threadId, bool $withHidden, int $limit, int $offset, bool $newestFirst = false): array
    {
        $posts = $this->replies($threadId, $withHidden);
        usort($posts, static fn (Post $a, Post $b): int => [$a->createdAt(), $a->id()] <=> [$b->createdAt(), $b->id()]);

        return \array_slice($newestFirst ? array_reverse($posts) : $posts, $offset, $limit);
    }

    #[Override]
    public function countReplies(string $threadId): int
    {
        return \count($this->replies($threadId, false));
    }

    #[Override]
    public function latestReplyAt(string $threadId): ?DateTimeImmutable
    {
        $latest = null;

        foreach ($this->replies($threadId, false) as $post) {
            $latest = null === $latest || $post->createdAt() > $latest ? $post->createdAt() : $latest;
        }

        return $latest;
    }

    #[Override]
    public function lastReplyBy(string $threadId, string $author): ?DateTimeImmutable
    {
        $latest = null;

        foreach ($this->replies($threadId, true) as $post) {
            if ($post->author() === $author && (null === $latest || $post->createdAt() > $latest)) {
                $latest = $post->createdAt();
            }
        }

        return $latest;
    }

    #[Override]
    public function countRepliesSince(string $author, DateTimeImmutable $since): int
    {
        return \count(array_filter($this->posts, static fn (Post $post): bool => $post->author() === $author && $post->createdAt() >= $since));
    }

    #[Override]
    public function countRepliesAfter(string $threadId, DateTimeImmutable $after): int
    {
        return \count(array_filter($this->replies($threadId, false), static fn (Post $post): bool => $post->createdAt() > $after));
    }

    #[Override]
    public function firstReplyAfter(string $threadId, DateTimeImmutable $after): ?Post
    {
        foreach ($this->postsIn($threadId, false, \count($this->posts) + 1, 0) as $post) {
            if ($post->createdAt() > $after) {
                return $post;
            }
        }

        return null;
    }

    #[Override]
    public function moveAll(string $fromThreadId, string $toThreadId): void
    {
        foreach ($this->replies($fromThreadId, true) as $post) {
            $post->moveTo($toThreadId);
        }

        foreach ($this->votes as $key => $vote) {
            if ($vote->threadId() === $fromThreadId) {
                $this->votes[$key] = new Vote($vote->subjectId(), $toThreadId, $vote->voter(), $vote->createdAt());
            }
        }
    }

    #[Override]
    public function vote(string $subjectId, string $voter): ?Vote
    {
        return $this->votes[$this->key($subjectId, $voter)] ?? null;
    }

    #[Override]
    public function saveVote(Vote $vote): void
    {
        $this->votes[$this->key($vote->subjectId(), $vote->voter())] = $vote;
    }

    #[Override]
    public function removeVotes(array $votes): void
    {
        foreach ($votes as $vote) {
            unset($this->votes[$this->key($vote->subjectId(), $vote->voter())]);
        }
    }

    #[Override]
    public function countVotes(string $subjectId): int
    {
        return \count(array_filter($this->votes, static fn (Vote $vote): bool => $vote->subjectId() === $subjectId));
    }

    #[Override]
    public function moveVotes(array $subjectIds, string $toThreadId): void
    {
        foreach ($this->votes as $key => $vote) {
            if (\in_array($vote->subjectId(), $subjectIds, true)) {
                $this->votes[$key] = new Vote($vote->subjectId(), $toThreadId, $vote->voter(), $vote->createdAt());
            }
        }
    }

    #[Override]
    public function votesBy(string $voter, int $limit): array
    {
        $votes = array_values(array_filter($this->votes, static fn (Vote $vote): bool => $vote->voter() === $voter));
        usort($votes, static fn (Vote $a, Vote $b): int => [$a->createdAt(), $a->subjectId()] <=> [$b->createdAt(), $b->subjectId()]);

        return \array_slice($votes, 0, $limit);
    }

    #[Override]
    public function votedAmong(string $voter, array $subjectIds): array
    {
        return array_values(array_filter($subjectIds, fn (string $id): bool => isset($this->votes[$this->key($id, $voter)])));
    }

    #[Override]
    public function readMark(string $threadId, string $member): ?ReadMark
    {
        return $this->marks[$this->key($threadId, $member)] ?? null;
    }

    #[Override]
    public function saveReadMark(ReadMark $mark): void
    {
        $this->marks[$this->key($mark->threadId(), $mark->member())] = $mark;
    }

    #[Override]
    public function readMarksAmong(string $member, array $threadIds): array
    {
        $marks = [];

        foreach ($threadIds as $threadId) {
            $mark = $this->marks[$this->key($threadId, $member)] ?? null;

            if (null !== $mark) {
                $marks[$threadId] = $mark->readAt();
            }
        }

        return $marks;
    }

    #[Override]
    public function removeReadMarksOf(string $member): int
    {
        $before = \count($this->marks);
        $this->marks = array_filter($this->marks, static fn (ReadMark $mark): bool => $mark->member() !== $member);

        return $before - \count($this->marks);
    }

    #[Override]
    public function revise(Post|Thread $post, Closure $change): void
    {
        if (!isset($this->posts[$post->id()]) && $post instanceof Post) {
            throw PostNotFound::of($post->id());
        }

        if (!isset($this->threads[$post->id()]) && $post instanceof Thread) {
            throw ThreadNotFound::of($post->id());
        }

        $former = $post->versionedState();
        $number = $post->versionNumber();
        $author = $post->versionAuthor();

        if ($change() && $post->versionedState() !== $former) {
            $version = new RecordVersion($post::TABLE, $post->id(), $number, $former, $post->editedAt() ?? $post->createdAt());
            $version->blameCreated($author);
            $this->formerTexts[$this->textsKey($post)] = [FormerText::of($version), ...$this->formerTexts($post, \PHP_INT_MAX)];
            $post->forkVersion();
        }
    }

    #[Override]
    public function isAnswered(Post|Thread $post): bool
    {
        return array_any($this->posts, static fn (Post $reply): bool => $reply->author() !== $post->author()
            && ($post instanceof Post ? $reply->threadId() === $post->threadId() && $reply->parentId() === $post->id() : $reply->threadId() === $post->id()));
    }

    #[Override]
    public function formerTexts(Post|Thread $post, int $limit): array
    {
        return \array_slice($this->formerTexts[$this->textsKey($post)] ?? [], 0, max(1, $limit));
    }

    #[Override]
    public function moveFormerTexts(Post|Thread $from, Post|Thread $to): void
    {
        while ($to->versionNumber() < $from->versionNumber()) {
            $to->forkVersion();
        }

        $this->formerTexts[$this->textsKey($to)] = $this->formerTexts($from, \PHP_INT_MAX);
        unset($this->formerTexts[$this->textsKey($from)]);
    }

    #[Override]
    public function writtenBy(string $author): array
    {
        $written = [];

        foreach ([$this->threads, $this->posts] as $posts) {
            $posts = array_filter($posts, static fn (Post|Thread $post): bool => $post->author() === $author);
            usort($posts, static fn (Post|Thread $a, Post|Thread $b): int => [$a->createdAt(), $a->id()] <=> [$b->createdAt(), $b->id()]);

            foreach ($posts as $post) {
                $written[] = [$post, $this->formerTexts($post, \PHP_INT_MAX)];
            }
        }

        return $written;
    }

    #[Override]
    public function reassign(string $author, string $replacement): int
    {
        $changed = 0;

        foreach ([...array_values($this->threads), ...array_values($this->posts)] as $post) {
            $key = $this->textsKey($post);

            if ($post->forget($author, $replacement)) {
                unset($this->formerTexts[$key]);
                ++$changed;
            }

            $this->formerTexts[$key] = array_map(static fn (FormerText $text): FormerText => $text->author === $author ? $text->by($replacement) : $text, $this->formerTexts[$key] ?? []);
        }

        return $changed;
    }

    /**
     * @return list<Post>
     */
    private function replies(string $threadId, bool $withHidden): array
    {
        return array_values(array_filter($this->posts, static fn (Post $post): bool => $post->threadId() === $threadId && ($withHidden || !$post->isHidden())));
    }

    private static function sortKey(Thread $thread, ThreadSort $sort): DateTimeImmutable|float|int
    {
        return match ($sort) {
            ThreadSort::Latest => $thread->lastActivityAt(),
            ThreadSort::New => $thread->createdAt(),
            ThreadSort::Top => $thread->upvotes(),
            ThreadSort::Hot => $thread->hotKey(),
        };
    }

    private function key(string $id, string $member): string
    {
        return $id."\0".$member;
    }

    /** The opening of a merged thread and the thread itself share their identifier. */
    private function textsKey(Post|Thread $post): string
    {
        return $post::TABLE.'|'.$post->id();
    }
}
