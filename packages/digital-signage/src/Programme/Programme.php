<?php

declare(strict_types=1);

namespace Phil\DigitalSignage\Programme;

use DateTimeImmutable;
use DateTimeZone;
use Phil\DigitalSignage\Instants;

/**
 * The programme of an event, as its frab schedule gives it: its rooms in the schedule's order and its talks, by start.
 */
final readonly class Programme
{
    /** @var list<Talk> */
    public array $talks;

    /**
     * @param list<string> $rooms
     * @param list<Talk>   $talks
     */
    public function __construct(
        public string $title,
        public DateTimeZone $timeZone,
        public array $rooms,
        array $talks,
    ) {
        $order = array_flip($rooms);
        $key = static fn (Talk $talk): array => [$talk->startsAt->getTimestamp(), $order[$talk->room] ?? \count($rooms), $talk->title];
        usort($talks, static fn (Talk $a, Talk $b): int => $key($a) <=> $key($b));
        $this->talks = $talks;
    }

    /**
     * @return list<Talk> by start
     */
    public function inRoom(string $room): array
    {
        return array_values(array_filter($this->talks, static fn (Talk $talk): bool => $talk->room === $room));
    }

    /**
     * The first instant after $now when a talk starts or ends, which changes what a screen shows.
     */
    public function nextChangeAfter(DateTimeImmutable $now): ?DateTimeImmutable
    {
        $instants = [];

        foreach ($this->talks as $talk) {
            $instants[] = $talk->startsAt;
            $instants[] = $talk->endsAt;
        }

        return Instants::firstAfter($instants, $now);
    }
}
