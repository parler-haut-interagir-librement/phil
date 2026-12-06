<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Infrastructure\Memory;

use DateTimeImmutable;
use Override;
use Phil\BookmarksBundle\Domain\Contract\BookmarkRepositoryInterface;
use Phil\BookmarksBundle\Domain\Model\Bookmark;
use Phil\BookmarksBundle\Domain\Model\BookmarkList;
use Phil\BookmarksBundle\Domain\ValueObject\Target;

/**
 * The bookmarks in memory, for tests and demonstrations: the objects saved are kept as they are, and lost with the
 * process. A transaction runs its work as it comes, without undoing it when it throws.
 */
final class InMemoryBookmarkRepository implements BookmarkRepositoryInterface
{
    /** @var array<string, Bookmark> */
    private array $bookmarks = [];

    /** @var array<string, BookmarkList> */
    private array $lists = [];

    #[Override]
    public function transactional(callable $work): mixed
    {
        return $work();
    }

    #[Override]
    public function find(string $id): ?Bookmark
    {
        return $this->bookmarks[$id] ?? null;
    }

    #[Override]
    public function findByTarget(string $member, Target $target): ?Bookmark
    {
        foreach ($this->bookmarks as $bookmark) {
            if ($bookmark->member() === $member && $bookmark->target()->key() === $target->key()) {
                return $bookmark;
            }
        }

        return null;
    }

    #[Override]
    public function save(Bookmark $bookmark): void
    {
        $this->bookmarks[$bookmark->id()] = $bookmark;
    }

    #[Override]
    public function remove(Bookmark $bookmark): void
    {
        unset($this->bookmarks[$bookmark->id()]);
    }

    #[Override]
    public function count(string $member): int
    {
        return \count($this->of($member));
    }

    #[Override]
    public function bookmarks(string $member, ?string $listId, int $limit, int $offset): array
    {
        $bookmarks = array_filter($this->of($member), static fn (Bookmark $bookmark): bool => null === $listId || $bookmark->listId() === $listId);
        usort($bookmarks, static fn (Bookmark $a, Bookmark $b): int => [$b->createdAt(), $b->id()] <=> [$a->createdAt(), $a->id()]);

        return \array_slice($bookmarks, $offset, $limit);
    }

    #[Override]
    public function among(string $member, array $targets): array
    {
        $found = array_filter($this->of($member), static fn (Bookmark $bookmark): bool => \in_array($bookmark->target()->id, $targets[$bookmark->target()->type] ?? [], true));
        usort($found, static function (Bookmark $a, Bookmark $b): int {
            $byType = $a->target()->type <=> $b->target()->type;

            return 0 !== $byType ? $byType : $a->target()->id <=> $b->target()->id;
        });

        return $found;
    }

    #[Override]
    public function due(DateTimeImmutable $now, int $limit): array
    {
        $due = array_filter($this->bookmarks, static fn (Bookmark $bookmark): bool => $bookmark->remindAt() instanceof DateTimeImmutable && $bookmark->remindAt() <= $now);
        usort($due, static fn (Bookmark $a, Bookmark $b): int => [$a->remindAt(), $a->id()] <=> [$b->remindAt(), $b->id()]);

        return \array_slice($due, 0, $limit);
    }

    #[Override]
    public function markTargetRemoved(Target $target, DateTimeImmutable $at): int
    {
        $changed = 0;

        foreach ($this->ofTarget($target) as $bookmark) {
            if (!$bookmark->isTargetRemoved()) {
                $bookmark->targetRemoved($at);
                ++$changed;
            }
        }

        return $changed;
    }

    #[Override]
    public function relabelTarget(Target $target, string $label): int
    {
        $changed = 0;

        foreach ($this->ofTarget($target) as $bookmark) {
            if ($bookmark->label() !== $label) {
                $bookmark->relabel($label);
                ++$changed;
            }
        }

        return $changed;
    }

    #[Override]
    public function findList(string $id): ?BookmarkList
    {
        return $this->lists[$id] ?? null;
    }

    #[Override]
    public function findListByName(string $member, string $nameKey): ?BookmarkList
    {
        foreach ($this->lists as $list) {
            if ($list->member() === $member && $list->nameKey() === $nameKey) {
                return $list;
            }
        }

        return null;
    }

    #[Override]
    public function findListByShareHash(string $hash): ?BookmarkList
    {
        foreach ($this->lists as $list) {
            if ($list->shareHash() === $hash) {
                return $list;
            }
        }

        return null;
    }

    #[Override]
    public function saveList(BookmarkList $list): void
    {
        $this->lists[$list->id()] = $list;
    }

    #[Override]
    public function removeList(BookmarkList $list): void
    {
        unset($this->lists[$list->id()]);

        foreach ($this->bookmarks as $bookmark) {
            if ($bookmark->listId() === $list->id()) {
                $bookmark->file(null);
            }
        }
    }

    #[Override]
    public function countLists(string $member): int
    {
        return \count($this->lists($member));
    }

    #[Override]
    public function lists(string $member): array
    {
        $lists = array_filter($this->lists, static fn (BookmarkList $list): bool => $list->member() === $member);
        usort($lists, static fn (BookmarkList $a, BookmarkList $b): int => $a->nameKey() <=> $b->nameKey());

        return $lists;
    }

    #[Override]
    public function allOf(string $member): array
    {
        $bookmarks = $this->of($member);
        usort($bookmarks, static fn (Bookmark $a, Bookmark $b): int => [$a->createdAt(), $a->id()] <=> [$b->createdAt(), $b->id()]);

        return $bookmarks;
    }

    #[Override]
    public function forget(string $member): int
    {
        $bookmarks = $this->of($member);

        foreach ($bookmarks as $bookmark) {
            unset($this->bookmarks[$bookmark->id()]);
        }

        foreach ($this->lists($member) as $list) {
            unset($this->lists[$list->id()]);
        }

        return \count($bookmarks);
    }

    /**
     * @return array<string, Bookmark>
     */
    private function of(string $member): array
    {
        return array_filter($this->bookmarks, static fn (Bookmark $bookmark): bool => $bookmark->member() === $member);
    }

    /**
     * @return array<string, Bookmark>
     */
    private function ofTarget(Target $target): array
    {
        return array_filter($this->bookmarks, static fn (Bookmark $bookmark): bool => $bookmark->target()->key() === $target->key());
    }
}
