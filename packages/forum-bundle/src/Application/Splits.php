<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Application;

use Phil\ForumBundle\Domain\Event\ThreadsMerged;
use Phil\ForumBundle\Domain\Event\ThreadSplit;
use Phil\ForumBundle\Domain\Exception\ModerationRefused;
use Phil\ForumBundle\Domain\Identifier;
use Phil\ForumBundle\Domain\Model\Post;
use Phil\ForumBundle\Domain\Model\Thread;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Merging a thread into another and splitting replies off into a new thread. The posts keep their identifiers, their
 * votes and the posts they answer, so that every address and every vote still leads to them. A moderator of each
 * forum involved. The service holds no state between calls.
 */
final readonly class Splits
{
    /** The most replies one split moves. */
    public const int MAX_SPLIT = 100;

    public function __construct(
        private Board $board,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
    ) {
    }

    /**
     * Merges a thread into another: its replies and votes move there, its opening becomes a reply there under the
     * same identifier, and the thread itself stays as a pointer that the pages follow.
     *
     * @throws ModerationRefused when both are the same thread
     */
    public function merge(string $threadId, string $intoThreadId, string $by): Thread
    {
        $by = Identifier::member($by);
        $from = $this->board->liveThread($threadId);
        $into = $this->board->liveThread($intoThreadId);

        if ($from->id() === $into->id()) {
            throw ModerationRefused::because('A thread merges into another.');
        }

        $this->board->moderator($by, $from->forum(), 'merges a thread');
        $this->board->moderator($by, $into->forum(), 'merges a thread');

        $opening = new Post($from->id(), $into->id(), $from->author(), trim(($from->link() ?? '')."\n\n".($from->body() ?? '')), null, $from->createdAt());
        $opening->show($from->visibility());
        $opening->carryEdit($from);

        $this->board->repository->moveAll($from->id(), $into->id());
        $opening->countVotes($this->board->repository->countVotes($from->id()));
        $this->board->repository->savePost($opening);
        $this->board->repository->moveFormerTexts($from, $opening);

        $from->mergeInto($into->id());
        $this->board->repository->save($from);
        $this->board->repository->retarget($from->id(), $into->id());
        $this->board->recount($into, $this->clock->now());
        $this->board->repository->save($into);
        $this->events?->dispatch(new ThreadsMerged($from->id(), $into->id(), $by));

        return $into;
    }

    /**
     * Splits replies off a thread into a new one, in the same forum or another: the earliest reply opens it under its
     * own identifier, with the title given, and the others follow.
     *
     * @param list<string> $postIds 1 to 100 replies of the thread
     *
     * @throws ModerationRefused when a reply is not of the thread, or the replies are none or too many
     */
    public function split(string $threadId, array $postIds, string $title, string $by, ?string $toForum = null): Thread
    {
        $by = Identifier::member($by);
        $from = $this->board->liveThread($threadId);
        $forum = null === $toForum ? $this->board->forum($from->forum()) : $this->board->forum($toForum);
        $this->board->moderator($by, $from->forum(), 'splits a thread');
        $this->board->moderator($by, $forum->key(), 'splits a thread');

        $posts = $this->posts($from, $postIds);
        $first = array_shift($posts);

        if ($this->board->repository->find($first->id()) instanceof Thread) {
            throw ModerationRefused::because('The earliest reply opened a thread already.');
        }

        $thread = new Thread($first->id(), $forum->key(), $first->author(), $title, null, $first->body(), [], $first->createdAt());
        $thread->show($first->visibility());
        $thread->countVotes($first->upvotes());
        $thread->carryEdit($first);

        $this->board->repository->save($thread);
        $this->board->repository->moveFormerTexts($first, $thread);
        $this->board->repository->moveVotes(array_merge([$first->id()], array_map(static fn (Post $post): string => $post->id(), $posts)), $thread->id());
        $this->board->repository->removePost($first, keepVotes: true);

        foreach ($posts as $post) {
            $post->moveTo($thread->id());
            $this->board->repository->savePost($post);
        }

        $now = $this->clock->now();
        $this->board->recount($thread, $now);
        $this->board->repository->save($thread);
        $this->board->recount($from, $now);
        $this->board->repository->save($from);
        $this->events?->dispatch(new ThreadSplit($from->id(), $thread->id(), $by));

        return $thread;
    }

    /**
     * @param list<string> $postIds
     *
     * @return non-empty-list<Post> the replies, the earliest first
     */
    private function posts(Thread $thread, array $postIds): array
    {
        $postIds = array_values(array_unique($postIds));

        if ([] === $postIds || \count($postIds) > self::MAX_SPLIT) {
            throw ModerationRefused::because(\sprintf('A split moves 1 to %d replies.', self::MAX_SPLIT));
        }

        $posts = [];

        foreach ($postIds as $postId) {
            $post = $this->board->post($postId);

            if ($post->threadId() !== $thread->id()) {
                throw ModerationRefused::because('A split moves replies of its own thread.');
            }

            $posts[] = $post;
        }

        usort($posts, static fn (Post $a, Post $b): int => [$a->createdAt(), $a->id()] <=> [$b->createdAt(), $b->id()]);

        return $posts;
    }
}
