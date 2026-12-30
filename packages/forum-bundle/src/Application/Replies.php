<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Application;

use Phil\ForumBundle\Domain\Enum\ForumAction;
use Phil\ForumBundle\Domain\Enum\Visibility;
use Phil\ForumBundle\Domain\Event\PostDeleted;
use Phil\ForumBundle\Domain\Event\ReplyPosted;
use Phil\ForumBundle\Domain\Event\VisibilityChanged;
use Phil\ForumBundle\Domain\Exception\ActionNotAllowed;
use Phil\ForumBundle\Domain\Exception\PostingRefused;
use Phil\ForumBundle\Domain\Identifier;
use Phil\ForumBundle\Domain\Model\Post;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Uid\Ulid;

/**
 * Replying in threads, revising, hiding and deleting replies.
 *
 * A reply answers the opening of the thread or one of its replies, whose identifier it keeps. The thread takes it
 * while open, not archived and visible; the policy decides who replies in the forum, the posting rules hold back new
 * accounts and the slow mode, and the author replied to may refuse replies from the member. Moderators skip the
 * closing, the slow mode and the limits. Each change is dispatched as a PSR-14 event that carries identifiers only.
 * The service holds no state between calls.
 */
final readonly class Replies
{
    /** The most replies a thread holds. */
    public const int MAX_PER_THREAD = 10_000;

    public function __construct(
        private Board $board,
        private PostingRules $rules,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
    ) {
    }

    /**
     * @param ?string $parentId the reply answered, of the same thread; the opening when null
     *
     * @throws ActionNotAllowed when the policy refuses, or the member replied to blocks the author
     * @throws PostingRefused   when the thread is closed, holds the most replies, the slow mode asks to wait, or the
     *                          author is a new account over its limits
     */
    public function reply(string $threadId, string $author, string $body, ?string $parentId = null): Post
    {
        $thread = $this->board->liveThread($threadId);
        $author = Identifier::member($author);
        $forum = $this->board->forum($thread->forum());
        $moderates = $this->board->moderates($author, $forum->key());

        if ($thread->isHidden() && !$moderates) {
            throw ActionNotAllowed::because('The thread is hidden.');
        }

        $this->board->allow(ForumAction::Reply, $author, $forum->key());

        if ($thread->isClosed() && !$moderates) {
            throw PostingRefused::because('The thread is closed.');
        }

        $recipient = $thread->author();

        if (null !== $parentId) {
            $parent = $this->board->post($parentId);

            if ($parent->threadId() !== $thread->id()) {
                throw ActionNotAllowed::because('A reply answers a post of its own thread.');
            }

            $recipient = $parent->author();
        }

        $now = $this->clock->now();
        $post = new Post(new Ulid()->toBase32(), $thread->id(), $author, $body, $parentId, $now);

        if (!$moderates) {
            $this->rules->checkReply($forum, $thread, $author, $post->body(), $recipient, $now);
        }

        if ($this->board->repository->countReplies($thread->id()) >= self::MAX_PER_THREAD) {
            throw PostingRefused::because(\sprintf('A thread holds at most %d replies.', self::MAX_PER_THREAD));
        }

        $this->board->repository->savePost($post);
        $this->board->recount($thread, $now);
        $this->board->repository->save($thread);
        $this->events?->dispatch(new ReplyPosted($post->id(), $thread->id(), $author, $post->parentId()));

        return $post;
    }

    /**
     * Changes the text of a reply, and keeps the one it had unless it is a correction. The author while the thread
     * takes replies, or a moderator.
     */
    public function revise(string $postId, string $by, string $body): Post
    {
        $post = $this->board->post($postId);
        $thread = $this->board->liveThread($post->threadId());
        $by = Identifier::member($by);
        $this->board->authorOrModerator($post->author(), $by, $thread->forum(), 'revises a reply');

        if (!$this->board->moderates($by, $thread->forum())) {
            if ($thread->isClosed()) {
                throw PostingRefused::because('The thread is closed.');
            }

            $this->rules->checkLinks($by, null, $body);
        }

        $body = Identifier::body($body);
        $now = $this->clock->now();
        $this->board->repository->revise($post, function () use ($post, $by, $body, $now): bool {
            $correction = $this->board->isCorrection($post, $by, $now);

            return $post->revise($body, $by, $now, $correction) && !$correction;
        });

        return $post;
    }

    /**
     * Deletes a reply with its votes; the replies that answered it keep its identifier. The author or a moderator.
     */
    public function delete(string $postId, string $by): void
    {
        $post = $this->board->post($postId);
        $thread = $this->board->thread($post->threadId());
        $by = Identifier::member($by);
        $this->board->authorOrModerator($post->author(), $by, $thread->forum(), 'deletes a reply');
        $this->erase($post, $by);
    }

    /**
     * Deletes the reply without checking who acts: the moderation queue applies its decision.
     *
     * @internal
     */
    public function erase(Post $post, string $by): void
    {
        $thread = $this->board->thread($post->threadId());
        $this->board->repository->removePost($post);
        $this->board->recount($thread, $this->clock->now());
        $this->board->repository->save($thread);
        $this->events?->dispatch(new PostDeleted($post->id(), $thread->id(), $by));
    }

    /**
     * Hides the reply from members, or shows it again. A moderator; the moderation queue does it through its target.
     */
    public function show(string $postId, string $by, Visibility $visibility): Post
    {
        $post = $this->board->post($postId);
        $by = Identifier::member($by);
        $this->board->moderator($by, $this->board->thread($post->threadId())->forum(), 'hides or shows a reply');

        return $this->apply($post, $visibility, $by);
    }

    /**
     * Sets the visibility without a person acting: the moderation queue applies its decision.
     *
     * @internal
     */
    public function apply(Post $post, Visibility $visibility, ?string $by = null): Post
    {
        if ($post->visibility() !== $visibility) {
            $post->show($visibility);
            $this->board->repository->savePost($post);
            $thread = $this->board->thread($post->threadId());
            $this->board->recount($thread, $this->clock->now());
            $this->board->repository->save($thread);
            $this->events?->dispatch(new VisibilityChanged($post->id(), $thread->id(), $visibility->value, $by));
        }

        return $post;
    }
}
