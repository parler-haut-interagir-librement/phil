<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Application;

use Phil\DoctrineBehaviours\Versions;
use Phil\ForumBundle\Domain\Enum\ForumAction;
use Phil\ForumBundle\Domain\Enum\PostSort;
use Phil\ForumBundle\Domain\Enum\ThreadSort;
use Phil\ForumBundle\Domain\Exception\ActionNotAllowed;
use Phil\ForumBundle\Domain\Exception\PostNotFound;
use Phil\ForumBundle\Domain\Exception\ThreadNotFound;
use Phil\ForumBundle\Domain\FormerText;
use Phil\ForumBundle\Domain\Identifier;
use Phil\ForumBundle\Domain\Model\Post;
use Phil\ForumBundle\Domain\Model\Thread;
use Phil\Ranking\Entry;
use Phil\Ranking\Ranker;
use Phil\Ranking\Sort;
use Psr\Clock\ClockInterface;

/**
 * What the pages read: the threads of a forum in an order, a page of a thread with its replies sorted, where a reply
 * lives, and the posts a member voted for. A viewer who moderates the forum sees what is hidden; a viewer named is
 * checked against the policy, and an anonymous viewer, null, is left to the application. Reading changes nothing.
 * The service holds no state between calls.
 */
final readonly class ForumPages
{
    /** The most replies sorted in memory by votes; the orders by date page through all of them. */
    public const int MAX_SORTED = 1000;

    /** The longest chain of merges followed. */
    private const int MAX_HOPS = 8;

    public function __construct(
        private Board $board,
        private Ranker $ranker,
        private ClockInterface $clock,
    ) {
    }

    /**
     * The threads of a forum, the pinned first, then in the order asked.
     *
     * @return list<Thread>
     *
     * @throws ActionNotAllowed when the policy refuses the viewer the forum
     */
    public function threads(string $forum, ThreadSort $sort = ThreadSort::Latest, ?string $viewer = null, int $limit = 30, int $offset = 0, bool $withArchived = false): array
    {
        Identifier::page($limit, $offset);
        $forum = $this->board->forum($forum)->key();

        return $this->board->repository->list($forum, $sort, $this->sees($viewer, $forum), $withArchived, $limit, $offset);
    }

    /**
     * A page of a thread, following the merges; a hidden thread is found by its moderators only.
     *
     * @throws ThreadNotFound   when no thread has the identifier, or the viewer may not see it
     * @throws ActionNotAllowed when the policy refuses the viewer the forum
     */
    public function page(string $threadId, ?string $viewer = null, PostSort $sort = PostSort::Oldest, int $limit = 50, int $offset = 0): ThreadPage
    {
        Identifier::page($limit, $offset);
        $thread = $this->board->thread($threadId);
        $redirected = false;

        for ($hops = 0; null !== $thread->mergedInto() && $hops < self::MAX_HOPS; ++$hops) {
            $thread = $this->board->thread($thread->mergedInto());
            $redirected = true;
        }

        $withHidden = $this->sees($viewer, $thread->forum());

        if (null !== $thread->mergedInto() || ($thread->isHidden() && !$withHidden)) {
            throw ThreadNotFound::of($threadId);
        }

        if (PostSort::Votes !== $sort) {
            return new ThreadPage($thread, $this->board->repository->postsIn($thread->id(), $withHidden, $limit, $offset, PostSort::Newest === $sort), $sort, $redirected);
        }

        $posts = $this->board->repository->postsIn($thread->id(), $withHidden, self::MAX_SORTED, 0);

        return new ThreadPage($thread, \array_slice($this->best($posts), $offset, $limit), $sort, $redirected);
    }

    /**
     * The thread a reply lives in now, after the splits and merges; null when it is gone.
     */
    public function locate(string $postId): ?string
    {
        return $this->board->repository->findPost(Identifier::id($postId, 'post'))?->threadId();
    }

    /**
     * The former texts of a reply or of the opening of a thread, the latest first: for its author and the moderators
     * of the forum only, and for the moderators alone once the post, or its thread, is hidden.
     *
     * @return list<FormerText>
     *
     * @throws PostNotFound     when no post has the identifier, or it is hidden from the viewer
     * @throws ActionNotAllowed when the viewer neither wrote the post nor moderates the forum, or the policy refuses
     *                          them the forum
     */
    public function history(string $postId, string $viewer, int $limit = Versions::DEFAULT_LIST_LIMIT): array
    {
        Identifier::page($limit, 0);
        $viewer = Identifier::member($viewer);
        $repository = $this->board->repository;
        $post = $repository->findPost(Identifier::id($postId, 'post')) ?? $repository->find($postId) ?? throw PostNotFound::of($postId);
        $thread = $post instanceof Post ? $this->board->thread($post->threadId()) : $post;

        if (!$this->sees($viewer, $thread->forum())) {
            if (null !== $thread->mergedInto() || $thread->isHidden() || $post->isHidden()) {
                throw PostNotFound::of($postId);
            }

            if ($post->author() !== $viewer) {
                throw ActionNotAllowed::because('Only its author or a moderator reads the former texts of a post.');
            }
        }

        return $repository->formerTexts($post, $limit);
    }

    /**
     * Which posts of the page the member voted for, to show their votes.
     *
     * @return list<string>
     */
    public function votedBy(string $voter, ThreadPage $page): array
    {
        return $this->board->repository->votedAmong(Identifier::member($voter), $page->subjectIds());
    }

    /**
     * Whether the viewer sees the hidden posts of the forum; a named viewer is checked against the policy first.
     */
    private function sees(?string $viewer, string $forum): bool
    {
        if (null === $viewer) {
            return false;
        }

        $viewer = Identifier::member($viewer);
        $this->board->allow(ForumAction::Read, $viewer, $forum);

        return $this->board->moderates($viewer, $forum);
    }

    /**
     * @param list<Post> $posts
     *
     * @return list<Post>
     */
    private function best(array $posts): array
    {
        $byId = [];

        foreach ($posts as $post) {
            $byId[$post->id()] = $post;
        }

        $sorted = [];

        foreach ($this->ranker->rank(Sort::Best, array_map(static fn (Post $post): Entry => $post->entry(), $byId), $this->clock->now()) as $ranked) {
            $sorted[] = $byId[$ranked->entry->id];
        }

        return $sorted;
    }
}
