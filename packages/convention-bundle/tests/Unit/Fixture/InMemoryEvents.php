<?php

declare(strict_types=1);

namespace Phil\ConventionBundle\Tests\Unit\Fixture;

use DateTimeInterface;
use Override;
use Phil\CalendarBundle\Domain\Model\Event;
use Phil\CalendarBundle\Domain\Model\EventHost;
use Phil\CalendarBundle\Domain\Repository\EventRepository;
use Phil\CalendarBundle\Domain\ValueObject\Member;

/**
 * The calendar's events in memory: what publishing the programme reads and writes of them.
 */
final class InMemoryEvents implements EventRepository
{
    /** @var array<string, Event> */
    public array $events = [];

    #[Override]
    public function save(Event $event): void
    {
        $this->events[$event->id] = $event;
    }

    #[Override]
    public function remove(Event $event): void
    {
        unset($this->events[$event->id]);
    }

    #[Override]
    public function get(string $id): ?Event
    {
        return $this->events[$id] ?? null;
    }

    #[Override]
    public function all(): array
    {
        return array_values($this->events);
    }

    #[Override]
    public function hostsOf(Event $event): array
    {
        return [];
    }

    #[Override]
    public function hostsOfEach(array $events): array
    {
        return [];
    }

    #[Override]
    public function saveHost(EventHost $host): void
    {
    }

    #[Override]
    public function removeHost(EventHost $host): void
    {
    }

    #[Override]
    public function proposed(int $limit = 100): array
    {
        return [];
    }

    #[Override]
    public function overlapping(DateTimeInterface $from, DateTimeInterface $through, ?string $hostKind = null, ?string $hostReference = null): array
    {
        return [];
    }

    #[Override]
    public function proposalsOf(Member $member, int $limit): array
    {
        return [];
    }

    #[Override]
    public function forgetProposer(Member $member): int
    {
        return 0;
    }
}
