<?php

declare(strict_types=1);

namespace Phil\CalendarBundle\Tests\Unit\Fixtures;

/**
 * A calendar subscribed to a feed, as a client of RFC 5545 and RFC 5546 keeps it: each component by its `UID` and its
 * `RECURRENCE-ID`, the copy it holds replaced only by one of a higher `SEQUENCE`. It reads what the tests need of a
 * file — lines unfolded, properties by name — and nothing of the rules.
 */
final class ICalendarClient
{
    /** @var array<string, array<string, string>> the components held, by `UID` and `RECURRENCE-ID` */
    private array $held = [];

    /**
     * Takes from a fetched file each component newer than the one held.
     */
    public function sync(string $file): void
    {
        $lines = explode("\r\n", str_replace("\r\n ", '', $file));
        $component = null;

        foreach ($lines as $line) {
            if ('BEGIN:VEVENT' === $line) {
                $component = [];
            } elseif ('END:VEVENT' === $line && null !== $component) {
                $this->keep($component);
                $component = null;
            } elseif (null !== $component && str_contains($line, ':')) {
                [$name, $value] = explode(':', $line, 2);
                $component[explode(';', $name)[0]] = $value;
            }
        }
    }

    /**
     * The component held for an event, or for one of its occurrences by its `RECURRENCE-ID` value.
     *
     * @return ?array<string, string>
     */
    public function component(string $uid, ?string $recurrenceId = null): ?array
    {
        return $this->held[$uid.'|'.$recurrenceId] ?? null;
    }

    /**
     * @param array<string, string> $component
     */
    private function keep(array $component): void
    {
        $key = ($component['UID'] ?? '').'|'.($component['RECURRENCE-ID'] ?? '');
        $held = $this->held[$key] ?? null;

        if (null === $held || (int) ($component['SEQUENCE'] ?? 0) > (int) ($held['SEQUENCE'] ?? 0)) {
            $this->held[$key] = $component;
        }
    }
}
