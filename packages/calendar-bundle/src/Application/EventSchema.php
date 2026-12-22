<?php

declare(strict_types=1);

namespace Phil\CalendarBundle\Application;

use DateTimeImmutable;
use Phil\CalendarBundle\Domain\Model\Event;
use Phil\CalendarBundle\Domain\ValueObject\Occurrence;
use Phil\Recurrence\Recurrence;
use Phil\Recurrence\RecurrenceRule;
use Phil\Recurrence\SchemaOrg;

/**
 * An event as schema.org reads it, an `Event`: its name and description, in the locale of the texts given, when it
 * starts and ends — dates alone for an all-day event —, its place — its venue, or the place said in words —, its page,
 * its status, its tags as keywords and, for a series, its `Schedule` from `phil/recurrence`, the occurrences taken away
 * included.
 *
 * The status is what search engines show instead of a wrong date: `EventCancelled`, `EventRescheduled` with the
 * `previousStartDate` of an event or an occurrence that moved, else `EventScheduled`.
 */
final class EventSchema
{
    /**
     * @return array<string, mixed>
     */
    public static function of(Event $event, ?EventTextSet $texts = null): array
    {
        $schema = self::schema($event, $event->start(), $event->end(), $event->url(), $event->isCancelled(), $event->previousStart(), $texts);
        $rule = $event->rule();

        if ($rule instanceof RecurrenceRule) {
            $schema['eventSchedule'] = SchemaOrg::of(Recurrence::of($event->start(), $rule, $event->exceptions(), $event->addedDates()));
        }

        return $schema;
    }

    /**
     * One occurrence on its own, without its event's schedule: its times, its page, and its status — cancelled, moved
     * from the start its rule gave it, or that of an event that does not repeat.
     *
     * @return array<string, mixed>
     */
    public static function ofOccurrence(Occurrence $occurrence, ?EventTextSet $texts = null): array
    {
        $event = $occurrence->event;
        $previous = $occurrence->previousStart ?? ($event->repeats() ? null : $event->previousStart());

        return self::schema($event, $occurrence->start, $occurrence->end, $event->urlOn($occurrence->recurrenceId()), $occurrence->isCancelled(), $previous, $texts);
    }

    /**
     * @return array<string, mixed>
     */
    private static function schema(Event $event, DateTimeImmutable $start, DateTimeImmutable $end, ?string $url, bool $cancelled, ?DateTimeImmutable $previousStart, ?EventTextSet $texts): array
    {
        $format = $event->isAllDay() ? 'Y-m-d' : \DATE_ATOM;
        $texts ??= new EventTextSet();
        $place = $texts->place($event);
        $status = match (true) {
            $cancelled => 'EventCancelled',
            $previousStart instanceof DateTimeImmutable => 'EventRescheduled',
            default => 'EventScheduled',
        };

        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Event',
            'name' => $texts->title($event),
            'description' => $texts->description($event),
            'startDate' => $start->format($format),
            'endDate' => $end->format($format),
            'location' => null === $place ? null : ['@type' => 'Place', 'name' => $place],
            'url' => $url,
            'eventStatus' => 'https://schema.org/'.$status,
            'previousStartDate' => $cancelled ? null : $previousStart?->format($format),
            'keywords' => [] === $event->tags() ? null : implode(', ', $event->tags()),
        ], static fn (mixed $value): bool => null !== $value);
    }
}
