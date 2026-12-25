<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Integration\Calendar;

use DateInterval;
use DateTimeImmutable;
use Override;
use Phil\CalendarBundle\Domain\Model\Event;
use Phil\CalendarBundle\Domain\Repository\EventRepository;
use Phil\CalendarBundle\Domain\ValueObject\Occurrence;
use Phil\ClassifiedsBundle\Application\Contract\HandoverEvents;
use Phil\ClassifiedsBundle\Domain\HandoverEvent;
use Psr\Clock\ClockInterface;

/**
 * The published events of phil/calendar-bundle. One that repeats stands for its next date, within a year.
 */
final readonly class CalendarHandoverEvents implements HandoverEvents
{
    private const string HORIZON = 'P1Y';

    /** Dates read of an event that repeats, to pass over those cancelled. */
    private const int DATES = 20;

    public function __construct(
        private EventRepository $events,
        private ClockInterface $clock,
    ) {
    }

    #[Override]
    public function find(string $id): ?HandoverEvent
    {
        $event = $this->events->get($id);

        return $event instanceof Event ? $this->next($event, $this->clock->now()) : null;
    }

    #[Override]
    public function upcoming(DateTimeImmutable $at, int $limit): array
    {
        $upcoming = [];

        foreach ($this->events->overlapping($at, $at->add(new DateInterval(self::HORIZON))) as $event) {
            $next = $this->next($event, $at);

            if ($next instanceof HandoverEvent) {
                $upcoming[] = $next;
            }
        }

        usort($upcoming, static fn (HandoverEvent $one, HandoverEvent $other): int => $one->startsAt <=> $other->startsAt);

        return \array_slice($upcoming, 0, max(0, $limit));
    }

    private function next(Event $event, DateTimeImmutable $at): ?HandoverEvent
    {
        if (!$event->isPublished() || $event->isCancelled()) {
            return null;
        }

        $date = array_find(
            $event->occurrences($at, $at->add(new DateInterval(self::HORIZON)), self::DATES),
            static fn (Occurrence $occurrence): bool => !$occurrence->isCancelled() && self::end($occurrence) > $at,
        );

        // The calendar takes in a title the format characters an ad refuses: one event must not fail the whole list.
        $name = trim((string) preg_replace('/(?!\s)\p{C}(?<!\x{200D})/u', '', $event->title()));

        return $date instanceof Occurrence && '' !== $name ? HandoverEvent::of($event->id, $name, $date->start, self::end($date), $event->timezone()) : null;
    }

    /**
     * A whole-day event gives its last day, included: it ends at the midnight that follows.
     */
    private static function end(Occurrence $occurrence): DateTimeImmutable
    {
        return $occurrence->event->isAllDay() ? $occurrence->end->setTimezone($occurrence->event->timezone())->add(new DateInterval('P1D'))->setTime(0, 0) : $occurrence->end;
    }
}
