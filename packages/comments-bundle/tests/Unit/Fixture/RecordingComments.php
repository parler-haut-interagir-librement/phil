<?php

declare(strict_types=1);

namespace Phil\CommentsBundle\Tests\Unit\Fixture;

use Closure;
use Override;
use Phil\CommentsBundle\Domain\Model\Comment;
use Phil\CommentsBundle\Domain\Repository\CommentRepository;
use Phil\CommentsBundle\Infrastructure\Memory\InMemoryCommentRepository;
use Phil\Resource\ResourceReference;

/**
 * Comments in memory, with the identifiers of those saved.
 */
final class RecordingComments implements CommentRepository
{
    /** @var list<string> */
    public array $saved = [];

    /** Whether another request deletes a comment just before it is edited. */
    public bool $gone = false;

    private readonly InMemoryCommentRepository $comments;

    public function __construct()
    {
        $this->comments = new InMemoryCommentRepository();
    }

    #[Override]
    public function get(string $id): ?Comment
    {
        return $this->comments->get($id);
    }

    #[Override]
    public function ofThreads(array $threads): array
    {
        return $this->comments->ofThreads($threads);
    }

    #[Override]
    public function save(Comment $comment): void
    {
        $this->saved[] = $comment->id;
        $this->comments->save($comment);
    }

    #[Override]
    public function remove(Comment $comment): void
    {
        $this->comments->remove($comment);
    }

    #[Override]
    public function edit(Comment $comment, Closure $change): bool
    {
        $this->saved[] = $comment->id;

        return !$this->gone && $this->comments->edit($comment, $change);
    }

    #[Override]
    public function formerTexts(Comment $comment, int $limit): array
    {
        return $this->comments->formerTexts($comment, $limit);
    }

    #[Override]
    public function by(ResourceReference $member): array
    {
        return $this->comments->by($member);
    }

    #[Override]
    public function reassign(ResourceReference $member, ResourceReference $standIn): int
    {
        return $this->comments->reassign($member, $standIn);
    }
}
