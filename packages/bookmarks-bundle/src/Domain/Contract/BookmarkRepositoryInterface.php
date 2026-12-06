<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Domain\Contract;

use DateTimeImmutable;
use Phil\BookmarksBundle\Domain\Model\Bookmark;
use Phil\BookmarksBundle\Domain\Model\BookmarkList;
use Phil\BookmarksBundle\Domain\ValueObject\Target;

/**
 * Where the bookmarks and their lists are kept. Each write is saved when the method returns, or when the outermost
 * `transactional()` call returns.
 */
interface BookmarkRepositoryInterface
{
    /**
     * Runs the work as one unit: every write it makes is saved together, or none when it throws; the store stays
     * usable after a refusal.
     *
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    public function transactional(callable $work): mixed;

    public function find(string $id): ?Bookmark;

    public function findByTarget(string $member, Target $target): ?Bookmark;

    public function save(Bookmark $bookmark): void;

    public function remove(Bookmark $bookmark): void;

    public function count(string $member): int;

    /**
     * The member's bookmarks, in a list or in all of them when null, the newest first, then by identifier.
     *
     * @return list<Bookmark>
     */
    public function bookmarks(string $member, ?string $listId, int $limit, int $offset): array;

    /**
     * The member's bookmarks on any of the targets, by target type then identifier.
     *
     * @param array<string, list<string>> $targets the identifiers by type
     *
     * @return list<Bookmark>
     */
    public function among(string $member, array $targets): array;

    /**
     * The bookmarks whose reminder is due at the moment given, the earliest first, then by identifier.
     *
     * @return list<Bookmark>
     */
    public function due(DateTimeImmutable $now, int $limit): array;

    /**
     * Marks every bookmark of the target removed, keeping the first date, and returns how many changed.
     */
    public function markTargetRemoved(Target $target, DateTimeImmutable $at): int;

    /**
     * Gives every bookmark of the target a new label, and returns how many changed.
     */
    public function relabelTarget(Target $target, string $label): int;

    public function findList(string $id): ?BookmarkList;

    public function findListByName(string $member, string $nameKey): ?BookmarkList;

    public function findListByShareHash(string $hash): ?BookmarkList;

    public function saveList(BookmarkList $list): void;

    /** Removes the list; its bookmarks stay, out of any list. */
    public function removeList(BookmarkList $list): void;

    public function countLists(string $member): int;

    /**
     * The member's lists, by name whatever its case.
     *
     * @return list<BookmarkList>
     */
    public function lists(string $member): array;

    /**
     * Every bookmark of the member, the oldest first, then by identifier: for an access request.
     *
     * @return list<Bookmark>
     */
    public function allOf(string $member): array;

    /**
     * Removes every bookmark and every list of the member, and returns how many bookmarks went.
     */
    public function forget(string $member): int;
}
