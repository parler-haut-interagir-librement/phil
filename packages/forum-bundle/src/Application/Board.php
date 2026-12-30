<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Application;

use DateTimeImmutable;
use Phil\DoctrineBehaviours\CorrectionWindow;
use Phil\ForumBundle\Application\Contract\ForumPolicyInterface;
use Phil\ForumBundle\Domain\Contract\ForumRepositoryInterface;
use Phil\ForumBundle\Domain\Enum\ForumAction;
use Phil\ForumBundle\Domain\Exception\ActionNotAllowed;
use Phil\ForumBundle\Domain\Exception\ForumNotFound;
use Phil\ForumBundle\Domain\Exception\InvalidForum;
use Phil\ForumBundle\Domain\Exception\PostNotFound;
use Phil\ForumBundle\Domain\Exception\ThreadNotFound;
use Phil\ForumBundle\Domain\Identifier;
use Phil\ForumBundle\Domain\Model\Forum;
use Phil\ForumBundle\Domain\Model\Post;
use Phil\ForumBundle\Domain\Model\Thread;
use Phil\Ranking\Ranker;
use Phil\Ranking\Sort;

/**
 * What the services share: finding the forums, threads and replies, the path of a forum, the rights of a member over
 * them, the counts and the Hot key of a thread. It holds no state between calls.
 *
 * @internal
 */
final readonly class Board
{
    /** The deepest a forum sits: a top forum is at depth 1. */
    public const int MAX_DEPTH = 8;

    public function __construct(
        public ForumRepositoryInterface $repository,
        public ForumPolicyInterface $policy,
        private Ranker $ranker,
        private CorrectionWindow $corrections = new CorrectionWindow(),
    ) {
    }

    public function forum(string $key): Forum
    {
        return $this->repository->findForum(Identifier::forum($key)) ?? throw ForumNotFound::of($key);
    }

    /**
     * The thread itself, merged or not.
     */
    public function thread(string $id): Thread
    {
        return $this->repository->find(Identifier::id($id, 'thread')) ?? throw ThreadNotFound::of($id);
    }

    /**
     * The thread, which takes changes: neither merged into another nor archived.
     *
     * @throws ActionNotAllowed when it is merged or archived
     */
    public function liveThread(string $id): Thread
    {
        $thread = $this->thread($id);

        if (null !== $thread->mergedInto()) {
            throw ActionNotAllowed::because('The thread was merged into another.');
        }

        if ($thread->isArchived()) {
            throw ActionNotAllowed::because('The thread is archived.');
        }

        return $thread;
    }

    public function post(string $id): Post
    {
        return $this->repository->findPost(Identifier::id($id, 'post')) ?? throw PostNotFound::of($id);
    }

    /**
     * The keys from the top forum down to the forum itself.
     *
     * @return non-empty-list<string>
     */
    public function path(string $forum): array
    {
        $path = [Identifier::forum($forum)];
        $parent = $this->forum($forum)->parent();

        while (null !== $parent) {
            if (\in_array($parent, $path, true) || \count($path) >= self::MAX_DEPTH) {
                throw InvalidForum::because(\sprintf('A forum sits at most %d levels deep, without cycles.', self::MAX_DEPTH));
            }

            array_unshift($path, $parent);
            $parent = $this->repository->findForum($parent)?->parent();
        }

        return $path;
    }

    /**
     * @throws ActionNotAllowed when the policy refuses the member the action in the forum
     */
    public function allow(ForumAction $action, string $member, string $forum): void
    {
        $refusal = $this->policy->refusal($action, $member, $this->path($forum));

        if (null !== $refusal) {
            throw ActionNotAllowed::because($refusal);
        }
    }

    public function moderates(string $member, string $forum): bool
    {
        return $this->policy->moderates($member, $this->path($forum));
    }

    /**
     * @throws ActionNotAllowed when the member does not moderate the forum
     */
    public function moderator(string $member, string $forum, string $what): void
    {
        if (!$this->moderates($member, $forum)) {
            throw ActionNotAllowed::because(\sprintf('Only a moderator %s.', $what));
        }
    }

    /**
     * @throws ActionNotAllowed when the member neither wrote the post nor moderates the forum
     */
    public function authorOrModerator(string $author, string $member, string $forum, string $what): void
    {
        if ($author !== $member && !$this->moderates($member, $forum)) {
            throw ActionNotAllowed::because(\sprintf('Only its author or a moderator %s.', $what));
        }
    }

    /**
     * Whether a revision is a correction that leaves neither a former text nor a mention: by the author, soon after
     * the publication, of a post nobody revised nor replied to.
     */
    public function isCorrection(Post|Thread $post, string $by, DateTimeImmutable $now): bool
    {
        return $post->author() === $by
            && !$post->editedAt() instanceof DateTimeImmutable
            && $this->corrections->covers($post->createdAt(), $now)
            && !$this->repository->isAnswered($post);
    }

    /**
     * Counts the visible replies and the votes of the thread again, and computes its Hot key at the instant given.
     */
    public function recount(Thread $thread, DateTimeImmutable $now): void
    {
        $thread->countReplies($this->repository->countReplies($thread->id()), $this->repository->latestReplyAt($thread->id()));
        $thread->countVotes($this->repository->countVotes($thread->id()));
        $this->rekey($thread, $now);
    }

    /**
     * Computes the Hot key of the thread again, at the instant given.
     */
    public function rekey(Thread $thread, DateTimeImmutable $now): void
    {
        $entry = $thread->entry();
        $thread->rekey($this->ranker->key(Sort::Hot, $entry, $now), $now, $this->ranker->refreshUntil($entry));
    }
}
