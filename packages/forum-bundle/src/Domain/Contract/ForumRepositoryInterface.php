<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Domain\Contract;

use Closure;
use DateTimeImmutable;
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
 * Where the forums, threads, replies, votes and read marks are kept. Each write is saved when the method returns.
 */
interface ForumRepositoryInterface
{
    public function findForum(string $key): ?Forum;

    public function saveForum(Forum $forum): void;

    public function removeForum(Forum $forum): void;

    /**
     * The forums under a parent, or at the top when null, by title then key; at most so many.
     *
     * @return list<Forum>
     */
    public function childrenOf(?string $parent, int $limit): array;

    /**
     * The forums that archive their inactive threads, by key, after the key given; at most so many.
     *
     * @return list<Forum>
     */
    public function archivingForums(?string $afterKey, int $limit): array;

    /** The threads of a forum, merged ones included. */
    public function countThreadsIn(string $forum): int;

    public function find(string $id): ?Thread;

    public function save(Thread $thread): void;

    /** Removes the thread, its replies, the votes on them, their former texts and the read marks. */
    public function remove(Thread $thread): void;

    /**
     * The threads of a forum, the pinned first, then in an order; ties fall to the newest, then to the identifier.
     * Merged threads never; hidden and archived threads only when asked.
     *
     * @return list<Thread>
     */
    public function list(string $forum, ThreadSort $sort, bool $withHidden, bool $withArchived, int $limit, int $offset): array;

    /**
     * The threads whose timer fell due at or before the instant, the earliest first.
     *
     * @return list<Thread>
     */
    public function dueTimers(DateTimeImmutable $now, int $limit): array;

    /**
     * The threads of a forum neither archived nor merged whose latest activity came before the instant; the oldest
     * first.
     *
     * @return list<Thread>
     */
    public function inactive(string $forum, DateTimeImmutable $before, int $limit): array;

    /**
     * The threads whose stored Hot key was computed before the instant it settles to zero; the oldest computed first.
     *
     * @return list<Thread>
     */
    public function staleKeys(int $limit): array;

    /** The threads a member started at or after the instant. */
    public function countThreadsSince(string $author, DateTimeImmutable $since): int;

    /**
     * The merged threads that still hold a title, a link or a text, as merges left them before 0.4; by identifier.
     *
     * @return list<Thread>
     */
    public function mergedWithText(int $limit): array;

    /** Points the threads merged into one thread to another, and returns how many. */
    public function retarget(string $fromThreadId, string $toThreadId): int;

    public function findPost(string $id): ?Post;

    public function savePost(Post $post): void;

    /** Removes the reply, its former texts and the votes on it, unless its votes went to a thread split off. */
    public function removePost(Post $post, bool $keepVotes = false): void;

    /**
     * The replies of a thread, the oldest first or the newest first; hidden ones only when asked.
     *
     * @return list<Post>
     */
    public function postsIn(string $threadId, bool $withHidden, int $limit, int $offset, bool $newestFirst = false): array;

    /** The visible replies of a thread. */
    public function countReplies(string $threadId): int;

    /** The latest visible reply of a thread. */
    public function latestReplyAt(string $threadId): ?DateTimeImmutable;

    /** When the member last replied in the thread. */
    public function lastReplyBy(string $threadId, string $author): ?DateTimeImmutable;

    /** The replies a member posted at or after the instant. */
    public function countRepliesSince(string $author, DateTimeImmutable $since): int;

    /** The visible replies of a thread posted after the instant. */
    public function countRepliesAfter(string $threadId, DateTimeImmutable $after): int;

    /** The first visible reply of a thread posted after the instant. */
    public function firstReplyAfter(string $threadId, DateTimeImmutable $after): ?Post;

    /** Moves every reply of a thread, and the votes on the thread and its replies, to another thread. */
    public function moveAll(string $fromThreadId, string $toThreadId): void;

    public function vote(string $subjectId, string $voter): ?Vote;

    public function saveVote(Vote $vote): void;

    /**
     * Removes the votes in one write.
     *
     * @param list<Vote> $votes
     */
    public function removeVotes(array $votes): void;

    public function countVotes(string $subjectId): int;

    /**
     * Points the votes on the subjects to another thread.
     *
     * @param list<string> $subjectIds
     */
    public function moveVotes(array $subjectIds, string $toThreadId): void;

    /**
     * The votes a member cast, at most so many.
     *
     * @return list<Vote>
     */
    public function votesBy(string $voter, int $limit): array;

    /**
     * Which of the subjects the member voted for.
     *
     * @param list<string> $subjectIds
     *
     * @return list<string>
     */
    public function votedAmong(string $voter, array $subjectIds): array;

    public function readMark(string $threadId, string $member): ?ReadMark;

    public function saveReadMark(ReadMark $mark): void;

    /**
     * The instants the member read the threads until, by thread; a thread never read is left out.
     *
     * @param list<string> $threadIds
     *
     * @return array<string, DateTimeImmutable>
     */
    public function readMarksAmong(string $member, array $threadIds): array;

    /** Removes the read marks of a member, and returns how many. */
    public function removeReadMarksOf(string $member): int;

    /**
     * Changes the text of a post as it is stored now, locked until the change is saved: of two revisions that meet,
     * the second keeps the text of the first. The change tells whether the text it replaces is kept.
     *
     * @param Closure(): bool $change changes the post given, once it is read again
     *
     * @throws PostNotFound|ThreadNotFound when the post was deleted meanwhile
     */
    public function revise(Post|Thread $post, Closure $change): void;

    /** Whether someone else than its author replied to the post; any reply in the thread answers its opening. */
    public function isAnswered(Post|Thread $post): bool;

    /**
     * The former texts of a post, the latest first; at most so many.
     *
     * @return list<FormerText>
     */
    public function formerTexts(Post|Thread $post, int $limit): array;

    /** Gives the former texts of a post to the one that replaces it, in a split or a merge. */
    public function moveFormerTexts(Post|Thread $from, Post|Thread $to): void;

    /**
     * The posts of an author with every former text, by identifier, the oldest first.
     *
     * @return list<array{Post|Thread, list<FormerText>}>
     */
    public function writtenBy(string $author): array;

    /**
     * Deletes the former texts of the threads and replies of an author, gives those posts to another member with what
     * the author revised in the posts of others, and returns how many posts changed.
     */
    public function reassign(string $author, string $replacement): int;
}
