<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Tests\Unit\Fixture;

use DateTimeImmutable;
use Override;
use Phil\BookmarksBundle\Domain\Contract\BookmarkRepositoryInterface;
use Phil\BookmarksBundle\Domain\Model\Bookmark;
use Phil\BookmarksBundle\Domain\Model\BookmarkList;
use Phil\BookmarksBundle\Domain\ValueObject\Target;
use Phil\BookmarksBundle\Infrastructure\Memory\InMemoryBookmarkRepository;

/**
 * The memory store, with the writes and the lookups by link recorded: a memory store keeps the objects themselves, so
 * that a change never saved would pass unseen without it.
 */
final class RecordingRepository implements BookmarkRepositoryInterface
{
    /** @var list<string> the identifiers of the bookmarks and lists saved, in order */
    public array $saved = [];

    /** @var list<string> the hashes looked for */
    public array $hashes = [];

    public function __construct(
        private readonly InMemoryBookmarkRepository $store = new InMemoryBookmarkRepository(),
    ) {
    }

    /**
     * The identifiers saved, then forgets them.
     *
     * @return list<string>
     */
    public function takeSaved(): array
    {
        $saved = $this->saved;
        $this->saved = [];

        return $saved;
    }

    #[Override]
    public function transactional(callable $work): mixed
    {
        return $this->store->transactional($work);
    }

    #[Override]
    public function find(string $id): ?Bookmark
    {
        return $this->store->find($id);
    }

    #[Override]
    public function findByTarget(string $member, Target $target): ?Bookmark
    {
        return $this->store->findByTarget($member, $target);
    }

    #[Override]
    public function save(Bookmark $bookmark): void
    {
        $this->saved[] = $bookmark->id();
        $this->store->save($bookmark);
    }

    #[Override]
    public function remove(Bookmark $bookmark): void
    {
        $this->store->remove($bookmark);
    }

    #[Override]
    public function count(string $member): int
    {
        return $this->store->count($member);
    }

    #[Override]
    public function bookmarks(string $member, ?string $listId, int $limit, int $offset): array
    {
        return $this->store->bookmarks($member, $listId, $limit, $offset);
    }

    #[Override]
    public function among(string $member, array $targets): array
    {
        return $this->store->among($member, $targets);
    }

    #[Override]
    public function due(DateTimeImmutable $now, int $limit): array
    {
        return $this->store->due($now, $limit);
    }

    #[Override]
    public function markTargetRemoved(Target $target, DateTimeImmutable $at): int
    {
        return $this->store->markTargetRemoved($target, $at);
    }

    #[Override]
    public function relabelTarget(Target $target, string $label): int
    {
        return $this->store->relabelTarget($target, $label);
    }

    #[Override]
    public function findList(string $id): ?BookmarkList
    {
        return $this->store->findList($id);
    }

    #[Override]
    public function findListByName(string $member, string $nameKey): ?BookmarkList
    {
        return $this->store->findListByName($member, $nameKey);
    }

    #[Override]
    public function findListByShareHash(string $hash): ?BookmarkList
    {
        $this->hashes[] = $hash;

        return $this->store->findListByShareHash($hash);
    }

    #[Override]
    public function saveList(BookmarkList $list): void
    {
        $this->saved[] = $list->id();
        $this->store->saveList($list);
    }

    #[Override]
    public function removeList(BookmarkList $list): void
    {
        $this->store->removeList($list);
    }

    #[Override]
    public function countLists(string $member): int
    {
        return $this->store->countLists($member);
    }

    #[Override]
    public function lists(string $member): array
    {
        return $this->store->lists($member);
    }

    #[Override]
    public function allOf(string $member): array
    {
        return $this->store->allOf($member);
    }

    #[Override]
    public function forget(string $member): int
    {
        return $this->store->forget($member);
    }
}
