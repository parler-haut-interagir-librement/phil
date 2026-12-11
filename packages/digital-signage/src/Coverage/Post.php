<?php

declare(strict_types=1);

namespace Phil\DigitalSignage\Coverage;

use DateTimeImmutable;
use Phil\DigitalSignage\Exception\InvalidSignage;
use Phil\DigitalSignage\Text;

/**
 * A post to staff during a shift — the entrance, first aid, the cash —, with its places, those filled, and the names of
 * the volunteers who agreed to be shown on a screen.
 */
final readonly class Post
{
    /**
     * @param list<string> $onDuty the names a screen may show, never more than the places filled
     *
     * @throws InvalidSignage
     */
    public function __construct(
        public string $id,
        public string $title,
        public DateTimeImmutable $startsAt,
        public DateTimeImmutable $endsAt,
        public int $capacity,
        public int $filled,
        public bool $critical = false,
        public string $location = '',
        public array $onDuty = [],
    ) {
        if ('' === $id || \in_array(Text::line($title, 200), [null, ''], true) || null === Text::line($location, 200)) {
            throw InvalidSignage::because('A post has an identifier, a title of 200 characters at most and a location of 200.');
        }

        if ($endsAt <= $startsAt) {
            throw InvalidSignage::because('A post ends after it starts.');
        }

        if ($capacity < 1 || $filled < 0 || $filled > $capacity || \count($onDuty) > $filled) {
            throw InvalidSignage::because('A post has at least one place, and no more filled places or names than places.');
        }
    }

    public function missing(): int
    {
        return $this->capacity - $this->filled;
    }

    public function status(): PostStatus
    {
        return match (true) {
            0 === $this->missing() => PostStatus::Filled,
            $this->critical => PostStatus::Critical,
            default => PostStatus::Missing,
        };
    }

    public function isUnderWayAt(DateTimeImmutable $now): bool
    {
        return $this->startsAt <= $now && $now < $this->endsAt;
    }

    /**
     * @return array{id: string, title: string, location: string, startsAt: string, endsAt: string, capacity: int, filled: int, missing: int, status: string, onDuty: list<string>}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'location' => $this->location,
            'startsAt' => $this->startsAt->format(\DATE_ATOM),
            'endsAt' => $this->endsAt->format(\DATE_ATOM),
            'capacity' => $this->capacity,
            'filled' => $this->filled,
            'missing' => $this->missing(),
            'status' => $this->status()->value,
            'onDuty' => $this->onDuty,
        ];
    }
}
