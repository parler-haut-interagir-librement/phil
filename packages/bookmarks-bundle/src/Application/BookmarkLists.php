<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Application;

use Phil\BookmarksBundle\Application\Contract\TargetPolicyInterface;
use Phil\BookmarksBundle\Domain\Contract\BookmarkRepositoryInterface;
use Phil\BookmarksBundle\Domain\Exception\InvalidBookmark;
use Phil\BookmarksBundle\Domain\Exception\LimitReached;
use Phil\BookmarksBundle\Domain\Exception\ListNameTaken;
use Phil\BookmarksBundle\Domain\Exception\ListNotFound;
use Phil\BookmarksBundle\Domain\Identifier;
use Phil\BookmarksBundle\Domain\Model\BookmarkList;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Ulid;

/**
 * A member's named lists: created, renamed, deleted with their bookmarks kept out of any list, and shared by a secret
 * link that shows their name and bookmarks, never their member nor their notes.
 */
final readonly class BookmarkLists
{
    public const int DEFAULT_MAX_LISTS = 100;

    public const int MAX_LISTS = 1_000;

    /** The length of a secret link: 256 random bits in base64url, without padding. */
    public const int TOKEN_LENGTH = 43;

    public function __construct(
        private BookmarkRepositoryInterface $repository,
        private TargetPolicyInterface $policy,
        private ClockInterface $clock,
        private int $maxLists = self::DEFAULT_MAX_LISTS,
    ) {
        if ($maxLists < 1 || $maxLists > self::MAX_LISTS) {
            throw InvalidBookmark::because(\sprintf('A member keeps 1 to %d lists at most.', self::MAX_LISTS));
        }
    }

    /**
     * @throws ListNameTaken when the member has a list of that name, whatever its case
     * @throws LimitReached  when the member keeps as many lists as allowed
     */
    public function create(string $member, string $name): BookmarkList
    {
        $member = Identifier::member($member);
        $list = new BookmarkList(new Ulid()->toBase32(), $member, $name, $this->clock->now());

        return $this->repository->transactional(function () use ($member, $list): BookmarkList {
            $this->free($member, $list->name(), $list->id());

            if ($this->repository->countLists($member) >= $this->maxLists) {
                throw LimitReached::lists($this->maxLists);
            }

            $this->repository->saveList($list);

            return $list;
        });
    }

    /**
     * @throws ListNameTaken when another list of the member has that name, whatever its case
     */
    public function rename(string $member, string $listId, string $name): BookmarkList
    {
        $list = $this->get($member, $listId);
        $name = Identifier::listName($name);

        return $this->repository->transactional(function () use ($list, $name): BookmarkList {
            $this->free($list->member(), $name, $list->id());
            $list->rename($name);
            $this->repository->saveList($list);

            return $list;
        });
    }

    /**
     * Deletes the list; its bookmarks stay, out of any list.
     */
    public function delete(string $member, string $listId): void
    {
        $this->repository->removeList($this->get($member, $listId));
    }

    /**
     * @throws ListNotFound when the member has no list by that identifier
     */
    public function get(string $member, string $listId): BookmarkList
    {
        $member = Identifier::member($member);
        $list = $this->repository->findList(Identifier::id($listId, 'list'));

        if (!$list instanceof BookmarkList || $list->member() !== $member) {
            throw ListNotFound::of($listId);
        }

        return $list;
    }

    /** The most lists a member keeps. */
    public function limit(): int
    {
        return $this->maxLists;
    }

    /**
     * The member's lists, by name.
     *
     * @return list<BookmarkList>
     */
    public function lists(string $member): array
    {
        return $this->repository->lists(Identifier::member($member));
    }

    /**
     * Shares the list by a new secret link and returns it, once: only its SHA-256 is kept, and the link given before
     * stops working.
     */
    public function share(string $member, string $listId): string
    {
        $list = $this->get($member, $listId);
        $token = sodium_bin2base64(random_bytes(32), \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
        $list->share(hash('sha256', $token), $this->clock->now());
        $this->repository->saveList($list);

        return $token;
    }

    /** Stops sharing the list: its link stops working. */
    public function unshare(string $member, string $listId): void
    {
        $list = $this->get($member, $listId);
        $list->unshare();

        $this->repository->saveList($list);
    }

    /**
     * The list a secret link shares, as its reader sees it: its name and bookmarks, the newest first, without the
     * member, the notes, the targets removed and the targets the policy hides from the reader. A page can therefore
     * hold fewer rows than asked.
     *
     * @param ?string $viewer the member reading, or null for a visitor
     *
     * @throws ListNotFound when no list is shared by that link
     */
    public function shared(string $token, ?string $viewer = null, int $limit = 50, int $offset = 0): SharedList
    {
        Identifier::page($limit, $offset);

        if (1 !== preg_match('/^[A-Za-z0-9_-]{43}$/D', $token)) {
            throw ListNotFound::shared();
        }

        $list = $this->repository->findListByShareHash(hash('sha256', $token));

        if (!$list instanceof BookmarkList) {
            throw ListNotFound::shared();
        }

        $bookmarks = [];

        foreach ($this->repository->bookmarks($list->member(), $list->id(), $limit, $offset) as $bookmark) {
            $target = $bookmark->target();

            if (!$bookmark->isTargetRemoved() && $this->policy->canSee($viewer, $target)) {
                $bookmarks[] = new SharedBookmark($target, $bookmark->label(), $bookmark->createdAt());
            }
        }

        return new SharedList($list->name(), $bookmarks);
    }

    private function free(string $member, string $name, string $listId): void
    {
        $other = $this->repository->findListByName($member, Identifier::nameKey($name));

        if ($other instanceof BookmarkList && $other->id() !== $listId) {
            throw ListNameTaken::of($name);
        }
    }
}
