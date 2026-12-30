<?php

declare(strict_types=1);

namespace Phil\CommentsBundle\Infrastructure\Memory;

use Closure;
use Override;
use Phil\CommentsBundle\Domain\Model\Comment;
use Phil\CommentsBundle\Domain\Repository\CommentRepository;
use Phil\CommentsBundle\Domain\ValueObject\FormerText;
use Phil\DoctrineBehaviours\Version\RecordVersion;
use Phil\Resource\ResourceReference;
use Symfony\Contracts\Service\ResetInterface;

/**
 * The comments in memory, for tests and examples. The bundle tags the store `kernel.reset`: it is emptied between two
 * requests, under PHP-FPM as in a worker, so that nothing a request writes reaches the next one, nor another member. A
 * test that reads what an earlier request wrote uses the Doctrine store on SQLite.
 */
final class InMemoryCommentRepository implements CommentRepository, ResetInterface
{
    /** @var array<string, Comment> */
    private array $comments = [];

    /** @var array<string, list<FormerText>> by comment, the latest first */
    private array $formerTexts = [];

    #[Override]
    public function get(string $id): ?Comment
    {
        return $this->comments[$id] ?? null;
    }

    #[Override]
    public function ofThreads(array $threads): array
    {
        $found = array_filter($this->comments, static fn (Comment $comment): bool => \in_array($comment->thread, $threads, true));
        usort($found, static function (Comment $a, Comment $b): int {
            $byTime = $a->createdAt()->getTimestamp() <=> $b->createdAt()->getTimestamp();

            return 0 === $byTime ? strcmp($a->id, $b->id) : $byTime;
        });

        return $found;
    }

    #[Override]
    public function save(Comment $comment): void
    {
        $this->comments[$comment->id] = $comment;
    }

    #[Override]
    public function remove(Comment $comment): void
    {
        unset($this->comments[$comment->id], $this->formerTexts[$comment->id]);
    }

    #[Override]
    public function edit(Comment $comment, Closure $change): bool
    {
        if (!isset($this->comments[$comment->id])) {
            return false;
        }

        $former = $comment->versionedState();
        $number = $comment->versionNumber();
        $author = $comment->versionAuthor();

        if ($change() && $comment->versionedState() !== $former) {
            $version = new RecordVersion(Comment::TABLE, $comment->id, $number, $former, $comment->editedAt() ?? $comment->createdAt());
            $version->blameCreated($author);
            $this->formerTexts[$comment->id] = [FormerText::of($version), ...$this->formerTexts[$comment->id] ?? []];
            $comment->forkVersion();
        }

        return true;
    }

    #[Override]
    public function formerTexts(Comment $comment, int $limit): array
    {
        return \array_slice($this->formerTexts[$comment->id] ?? [], 0, max(1, $limit));
    }

    #[Override]
    public function by(ResourceReference $member): array
    {
        $found = array_filter($this->comments, static fn (Comment $comment): bool => $comment->isBy($member));
        usort($found, static fn (Comment $a, Comment $b): int => [$a->createdAt(), $a->id] <=> [$b->createdAt(), $b->id]);

        return array_map(fn (Comment $comment): array => [$comment, $this->formerTexts[$comment->id] ?? []], $found);
    }

    #[Override]
    public function reassign(ResourceReference $member, ResourceReference $standIn): int
    {
        $changed = 0;

        foreach ($this->comments as $id => $comment) {
            if ($comment->forget($member, $standIn)) {
                unset($this->formerTexts[$id]);
                ++$changed;
            }

            $this->formerTexts[$id] = array_map(static fn (FormerText $text): FormerText => $text->isBy($member) ? $text->by($standIn) : $text, $this->formerTexts[$id] ?? []);
        }

        return $changed;
    }

    #[Override]
    public function reset(): void
    {
        $this->comments = [];
        $this->formerTexts = [];
    }
}
