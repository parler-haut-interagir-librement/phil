<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Application;

use Phil\BookmarksBundle\Domain\Contract\BookmarkRepositoryInterface;
use Phil\BookmarksBundle\Domain\Event\BookmarkReminderDue;
use Phil\BookmarksBundle\Domain\Exception\InvalidBookmark;
use Phil\BookmarksBundle\Domain\Model\Bookmark;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Sends the reminders that are due: a batch is saved as sent in one transaction, then one `BookmarkReminderDue` is
 * dispatched by reminder, for the application to tell its members. One worker at a time: two running together could
 * read the same batch before either saves it.
 */
final readonly class Reminders
{
    public const int DEFAULT_LIMIT = 100;

    public const int MAX_LIMIT = 1_000;

    public function __construct(
        private BookmarkRepositoryInterface $repository,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
    ) {
    }

    /**
     * Sends at most so many reminders due, the earliest first, and returns how many were sent.
     */
    public function sendDue(int $limit = self::DEFAULT_LIMIT): int
    {
        if ($limit < 1 || $limit > self::MAX_LIMIT) {
            throw InvalidBookmark::because(\sprintf('A batch sends 1 to %d reminders.', self::MAX_LIMIT));
        }

        $now = $this->clock->now();

        /** @var list<Bookmark> $sent */
        $sent = $this->repository->transactional(function () use ($now, $limit): array {
            $due = $this->repository->due($now, $limit);

            foreach ($due as $bookmark) {
                $bookmark->reminded($now);
                $this->repository->save($bookmark);
            }

            return $due;
        });

        foreach ($sent as $bookmark) {
            $target = $bookmark->target();
            $this->events?->dispatch(new BookmarkReminderDue($bookmark->id(), $bookmark->member(), $target->type, $target->id));
        }

        return \count($sent);
    }
}
