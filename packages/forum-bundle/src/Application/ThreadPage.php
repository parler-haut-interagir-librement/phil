<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Application;

use Phil\ForumBundle\Domain\Enum\PostSort;
use Phil\ForumBundle\Domain\Model\Post;
use Phil\ForumBundle\Domain\Model\Thread;

/**
 * One page of a thread: the thread, a slice of its replies in an order, and whether the address asked for led here
 * through a merge, so that the page answers with a redirection.
 */
final readonly class ThreadPage
{
    /**
     * @param list<Post> $posts
     */
    public function __construct(
        public Thread $thread,
        public array $posts,
        public PostSort $sort,
        public bool $redirected,
    ) {
    }

    /**
     * The thread and the replies of the page, to ask which the viewer voted for.
     *
     * @return list<string>
     */
    public function subjectIds(): array
    {
        return [$this->thread->id(), ...array_map(static fn (Post $post): string => $post->id(), $this->posts)];
    }
}
