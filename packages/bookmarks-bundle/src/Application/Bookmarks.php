<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Application;

use DateTimeImmutable;
use Phil\BookmarksBundle\Application\Contract\TargetPolicyInterface;
use Phil\BookmarksBundle\Domain\Contract\BookmarkRepositoryInterface;
use Phil\BookmarksBundle\Domain\Event\BookmarkAdded;
use Phil\BookmarksBundle\Domain\Event\BookmarkRemoved;
use Phil\BookmarksBundle\Domain\Exception\BookmarkNotFound;
use Phil\BookmarksBundle\Domain\Exception\InvalidBookmark;
use Phil\BookmarksBundle\Domain\Exception\LimitReached;
use Phil\BookmarksBundle\Domain\Exception\ListNotFound;
use Phil\BookmarksBundle\Domain\Exception\TargetNotAllowed;
use Phil\BookmarksBundle\Domain\Identifier;
use Phil\BookmarksBundle\Domain\Model\Bookmark;
use Phil\BookmarksBundle\Domain\Model\BookmarkList;
use Phil\BookmarksBundle\Domain\ValueObject\Target;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Uid\Ulid;

/**
 * A member's bookmarks: added once per target, removed, toggled by a button, annotated, filed in a list, reminded of
 * at a date. A member only ever reaches their own: the bookmark of another member answers as an unknown one.
 */
final readonly class Bookmarks
{
    public const int DEFAULT_MAX_BOOKMARKS = 5_000;

    public const int MAX_BOOKMARKS = 100_000;

    /** @var array<string, string> */
    private array $targetTypes;

    /**
     * @param list<string> $targetTypes the target types bookmarked; every type when empty
     */
    public function __construct(
        private BookmarkRepositoryInterface $repository,
        private TargetPolicyInterface $policy,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
        array $targetTypes = [],
        private int $maxBookmarks = self::DEFAULT_MAX_BOOKMARKS,
    ) {
        if ($maxBookmarks < 1 || $maxBookmarks > self::MAX_BOOKMARKS) {
            throw InvalidBookmark::because(\sprintf('A member keeps 1 to %d bookmarks at most.', self::MAX_BOOKMARKS));
        }

        $types = [];

        foreach ($targetTypes as $type) {
            $types[$type] = Identifier::type($type);
        }

        $this->targetTypes = $types;
    }

    /**
     * Bookmarks the target for the member, with its title as the label; a target already kept answers its bookmark
     * as it is.
     *
     * @param ?DateTimeImmutable $keptAt when the member kept it elsewhere, for an import: a later date gives now
     * @param ?string            $listId one of the member's lists; none when null
     *
     * @throws TargetNotAllowed when the type is not bookmarked or the policy refuses
     * @throws LimitReached     when the member keeps as many bookmarks as allowed
     * @throws ListNotFound     when the member has no list by that identifier
     */
    public function add(string $member, Target $target, string $label, ?DateTimeImmutable $keptAt = null, string $note = '', ?string $listId = null): Bookmark
    {
        $member = Identifier::member($member);
        $label = Identifier::label($label);
        $this->allow($member, $target);

        if (null !== $listId) {
            $this->list($member, $listId);
        }

        [$bookmark, $added] = $this->repository->transactional(function () use ($member, $target, $label, $keptAt, $note, $listId): array {
            $kept = $this->repository->findByTarget($member, $target);

            if ($kept instanceof Bookmark) {
                return [$kept, false];
            }

            if ($this->repository->count($member) >= $this->maxBookmarks) {
                throw LimitReached::bookmarks($this->maxBookmarks);
            }

            $now = $this->clock->now();
            $bookmark = new Bookmark(new Ulid()->toBase32(), $member, $target, $label, $keptAt instanceof DateTimeImmutable ? min($keptAt, $now) : $now);
            $bookmark->annotate($note);
            $bookmark->file($listId);

            $this->repository->save($bookmark);

            return [$bookmark, true];
        });

        if ($added) {
            $this->events?->dispatch(new BookmarkAdded($bookmark->id(), $member, $target->type, $target->id));
        }

        return $bookmark;
    }

    /**
     * @throws BookmarkNotFound when the member keeps no bookmark by that identifier
     */
    public function remove(string $member, string $bookmarkId): void
    {
        $this->forget($this->get($member, $bookmarkId));
    }

    /**
     * Bookmarks the target, or removes the bookmark the member already keeps on it: the bookmark kept, or null when
     * it was removed.
     */
    public function toggle(string $member, Target $target, string $label): ?Bookmark
    {
        $kept = $this->find($member, $target);

        if (!$kept instanceof Bookmark) {
            return $this->add($member, $target, $label);
        }

        $this->forget($kept);

        return null;
    }

    /**
     * @throws BookmarkNotFound when the member keeps no bookmark by that identifier
     */
    public function get(string $member, string $bookmarkId): Bookmark
    {
        $member = Identifier::member($member);
        $bookmark = $this->repository->find(Identifier::id($bookmarkId, 'bookmark'));

        if (!$bookmark instanceof Bookmark || $bookmark->member() !== $member) {
            throw BookmarkNotFound::of($bookmarkId);
        }

        return $bookmark;
    }

    /** The member's bookmark on the target, if they keep one. */
    public function find(string $member, Target $target): ?Bookmark
    {
        return $this->repository->findByTarget(Identifier::member($member), $target);
    }

    /**
     * Which of the targets of a page the member keeps, by target key (`type:id`): one call for a page of buttons.
     *
     * @param list<Target> $targets
     *
     * @return array<string, Bookmark>
     */
    public function among(string $member, array $targets): array
    {
        $member = Identifier::member($member);

        if (\count($targets) > Identifier::MAX_AMONG) {
            throw InvalidBookmark::because(\sprintf("A member's bookmarks are looked for among %d targets at most.", Identifier::MAX_AMONG));
        }

        $byType = [];

        foreach ($targets as $target) {
            $byType[$target->type][] = $target->id;
        }

        $found = [];

        foreach ($this->repository->among($member, $byType) as $bookmark) {
            $found[$bookmark->target()->key()] = $bookmark;
        }

        return $found;
    }

    /**
     * The member's bookmarks, in one of their lists or in all of them when null, the newest first.
     *
     * @return list<Bookmark>
     *
     * @throws ListNotFound when the member has no list by that identifier
     */
    public function bookmarks(string $member, ?string $listId = null, int $limit = 50, int $offset = 0): array
    {
        $member = Identifier::member($member);
        Identifier::page($limit, $offset);

        if (null !== $listId) {
            $this->list($member, $listId);
        }

        return $this->repository->bookmarks($member, $listId, $limit, $offset);
    }

    public function count(string $member): int
    {
        return $this->repository->count(Identifier::member($member));
    }

    /** The most bookmarks a member keeps. */
    public function limit(): int
    {
        return $this->maxBookmarks;
    }

    /** Whether the member may bookmark the target: its type is bookmarked, and the policy agrees. */
    public function allows(string $member, Target $target): bool
    {
        return ([] === $this->targetTypes || isset($this->targetTypes[$target->type])) && $this->policy->canBookmark(Identifier::member($member), $target);
    }

    /**
     * Replaces the member's note on the bookmark; an empty note takes it away.
     */
    public function annotate(string $member, string $bookmarkId, string $note): Bookmark
    {
        $bookmark = $this->get($member, $bookmarkId);
        $bookmark->annotate($note);

        $this->repository->save($bookmark);

        return $bookmark;
    }

    /**
     * Sets the date the member wants to be reminded of the target, in the future and ten years ahead at most, or takes
     * the reminder away when null.
     */
    public function remind(string $member, string $bookmarkId, ?DateTimeImmutable $at): Bookmark
    {
        $bookmark = $this->get($member, $bookmarkId);
        $bookmark->remind($at, $this->clock->now());

        $this->repository->save($bookmark);

        return $bookmark;
    }

    /**
     * Files the bookmark in one of the member's lists, or out of any when null.
     *
     * @throws ListNotFound when the member has no list by that identifier
     */
    public function file(string $member, string $bookmarkId, ?string $listId): Bookmark
    {
        $bookmark = $this->get($member, $bookmarkId);

        if (null !== $listId) {
            $this->list($bookmark->member(), $listId);
        }

        $bookmark->file($listId);
        $this->repository->save($bookmark);

        return $bookmark;
    }

    private function allow(string $member, Target $target): void
    {
        if ([] !== $this->targetTypes && !isset($this->targetTypes[$target->type])) {
            throw TargetNotAllowed::type($target->type);
        }

        if (!$this->policy->canBookmark($member, $target)) {
            throw TargetNotAllowed::of($target->key());
        }
    }

    private function list(string $member, string $listId): void
    {
        $list = $this->repository->findList(Identifier::id($listId, 'list'));

        if (!$list instanceof BookmarkList || $list->member() !== $member) {
            throw ListNotFound::of($listId);
        }
    }

    private function forget(Bookmark $bookmark): void
    {
        $target = $bookmark->target();
        $this->repository->remove($bookmark);
        $this->events?->dispatch(new BookmarkRemoved($bookmark->id(), $bookmark->member(), $target->type, $target->id));
    }
}
