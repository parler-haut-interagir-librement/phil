<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Tests\Unit\Infrastructure\Comments;

use Override;
use Phil\CommentsBundle\Application\CommentPolicy;
use Phil\CommentsBundle\Domain\Model\Comment;
use Phil\CommentsBundle\Domain\Model\Thread;
use Phil\Resource\ResourceReference;

/**
 * A policy of an application that lets nobody comment.
 */
final class RefusingPolicy implements CommentPolicy
{
    #[Override]
    public function mayRead(ResourceReference $reader, ResourceReference $subject): bool
    {
        return true;
    }

    #[Override]
    public function mayComment(ResourceReference $author, ResourceReference $subject): bool
    {
        return false;
    }

    #[Override]
    public function mayResolve(ResourceReference $actor, Thread $thread): bool
    {
        return false;
    }

    #[Override]
    public function mayDecide(ResourceReference $actor, Thread $thread): bool
    {
        return false;
    }

    #[Override]
    public function mayModerate(ResourceReference $actor, Comment $comment): bool
    {
        return false;
    }
}
