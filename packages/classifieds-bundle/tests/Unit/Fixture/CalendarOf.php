<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Tests\Unit\Fixture;

use BadMethodCallException;
use DateTimeInterface;
use Override;
use Phil\CalendarBundle\Domain\Model\Event;
use Phil\CalendarBundle\Domain\Model\EventHost;
use Phil\CalendarBundle\Domain\Repository\EventRepository;
use Phil\CalendarBundle\Domain\ValueObject\Member;

/**
 * The events given, for who only reads them.
 */
final readonly class CalendarOf implements EventRepository
{
    /** @var array<array-key, Event> */
    private array $events;

    public function __construct(Event ...$events)
    {
        $this->events = $events;
    }

    #[Override]
    public function get(string $id): ?Event
    {
        return array_find($this->events, static fn (Event $event): bool => $event->id === $id);
    }

    #[Override]
    public function all(): array
    {
        return array_values($this->events);
    }

    #[Override]
    public function overlapping(DateTimeInterface $from, DateTimeInterface $through, ?string $hostKind = null, ?string $hostReference = null): array
    {
        return array_values(array_filter($this->events, static fn (Event $event): bool => [] !== $event->occurrences($from, $through, 1)));
    }

    #[Override]
    public function save(Event $event): void
    {
        throw new BadMethodCallException();
    }

    #[Override]
    public function remove(Event $event): void
    {
        throw new BadMethodCallException();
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
        throw new BadMethodCallException();
    }

    #[Override]
    public function removeHost(EventHost $host): void
    {
        throw new BadMethodCallException();
    }

    #[Override]
    public function proposed(int $limit = 100): array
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
