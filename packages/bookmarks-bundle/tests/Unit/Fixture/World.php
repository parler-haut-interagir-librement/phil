<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Tests\Unit\Fixture;

use Phil\BookmarksBundle\Application\BookmarkLists;
use Phil\BookmarksBundle\Application\BookmarkMaintenance;
use Phil\BookmarksBundle\Application\Bookmarks;
use Phil\BookmarksBundle\Application\Reminders;
use Phil\BookmarksBundle\Domain\Model\Bookmark;
use Phil\BookmarksBundle\Domain\ValueObject\Target;
use Symfony\Component\Clock\MockClock;

/**
 * The services of the bundle over a memory store, a clock that stands still and a recording dispatcher.
 */
final class World
{
    public RecordingRepository $repository;

    public MockClock $clock;

    public RecordingDispatcher $events;

    public RulesPolicy $policy;

    public Bookmarks $bookmarks;

    public BookmarkLists $lists;

    public Reminders $reminders;

    public BookmarkMaintenance $maintenance;

    /**
     * @param list<string> $targetTypes
     */
    public function __construct(array $targetTypes = [], int $maxBookmarks = Bookmarks::DEFAULT_MAX_BOOKMARKS, int $maxLists = BookmarkLists::DEFAULT_MAX_LISTS)
    {
        $this->repository = new RecordingRepository();
        $this->clock = new MockClock('2026-12-02 10:00:00 UTC');
        $this->events = new RecordingDispatcher();
        $this->policy = new RulesPolicy();
        $this->bookmarks = new Bookmarks($this->repository, $this->policy, $this->clock, $this->events, $targetTypes, $maxBookmarks);
        $this->lists = new BookmarkLists($this->repository, $this->policy, $this->clock, $maxLists);
        $this->reminders = new Reminders($this->repository, $this->clock, $this->events);
        $this->maintenance = new BookmarkMaintenance($this->repository, $this->clock);
    }

    public static function lesson(string $id = '1'): Target
    {
        return new Target('lesson', $id);
    }

    public function add(string $member = 'ana', ?Target $target = null, string $label = 'Lesson'): Bookmark
    {
        $bookmark = $this->bookmarks->add($member, $target ?? self::lesson(), $label);
        $this->events->take();
        $this->repository->takeSaved();

        return $bookmark;
    }
}
