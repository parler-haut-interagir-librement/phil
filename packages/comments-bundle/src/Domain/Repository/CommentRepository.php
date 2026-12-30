<?php

declare(strict_types=1);

namespace Phil\CommentsBundle\Domain\Repository;

use Closure;
use Phil\CommentsBundle\Domain\Model\Comment;
use Phil\CommentsBundle\Domain\ValueObject\FormerText;
use Phil\Resource\ResourceReference;

/**
 * Where the comments of threads are kept.
 */
interface CommentRepository
{
    public function get(string $id): ?Comment;

    /**
     * The comments of these threads, oldest first.
     *
     * @param list<string> $threads
     *
     * @return list<Comment>
     */
    public function ofThreads(array $threads): array;

    /**
     * Keeps a new comment, or the changes made to one.
     */
    public function save(Comment $comment): void;

    /**
     * Changes a comment as it is stored now, locked until the change is saved: of two edits that meet, the second
     * keeps the text of the first. The change tells whether the text it replaces is kept.
     *
     * @param Closure(): bool $change changes the comment given, once it is read again
     *
     * @return bool false when the comment was deleted meanwhile, and nothing was changed
     */
    public function edit(Comment $comment, Closure $change): bool;

    /**
     * The former texts of a comment, the latest first; at most so many.
     *
     * @return list<FormerText>
     */
    public function formerTexts(Comment $comment, int $limit): array;

    /**
     * The comments a member wrote, oldest first, each with every former text.
     *
     * @return list<array{Comment, list<FormerText>}>
     */
    public function by(ResourceReference $member): array;

    /**
     * Deletes the former texts of a member's comments, gives those comments to another reference with what the member
     * edited in the comments of others, and returns how many comments changed.
     */
    public function reassign(ResourceReference $member, ResourceReference $standIn): int;

    /**
     * Removes the comment and its former texts.
     */
    public function remove(Comment $comment): void;
}
