<?php

declare(strict_types=1);

namespace Phil\DigitalSignage\Programme;

use DateTimeImmutable;

/**
 * One event of a programme, a talk or a workshop, as a screen shows it: its room, its time and who gives it.
 */
final readonly class Talk
{
    /**
     * @param list<string> $speakers
     */
    public function __construct(
        public string $id,
        public string $title,
        public string $room,
        public DateTimeImmutable $startsAt,
        public DateTimeImmutable $endsAt,
        public string $subtitle = '',
        public string $track = '',
        public string $type = '',
        public string $language = '',
        public array $speakers = [],
    ) {
    }

    public function isOnAt(DateTimeImmutable $now): bool
    {
        return $this->startsAt <= $now && $now < $this->endsAt;
    }

    /**
     * @return array{id: string, title: string, subtitle: string, room: string, track: string, type: string, language: string, speakers: list<string>, startsAt: string, endsAt: string}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'subtitle' => $this->subtitle,
            'room' => $this->room,
            'track' => $this->track,
            'type' => $this->type,
            'language' => $this->language,
            'speakers' => $this->speakers,
            'startsAt' => $this->startsAt->format(\DATE_ATOM),
            'endsAt' => $this->endsAt->format(\DATE_ATOM),
        ];
    }
}
