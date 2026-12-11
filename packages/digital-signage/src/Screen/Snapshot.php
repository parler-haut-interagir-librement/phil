<?php

declare(strict_types=1);

namespace Phil\DigitalSignage\Screen;

use DateTimeImmutable;
use Phil\DigitalSignage\Announcement\Announcement;
use Phil\DigitalSignage\Coverage\Coverage;
use Phil\DigitalSignage\Coverage\Post;
use Phil\DigitalSignage\Programme\RoomNow;

/**
 * What one screen shows at one instant, with the instant it was made, the instant it should be made again, and a
 * version that changes only when what it shows changes.
 */
final readonly class Snapshot
{
    /** The SHA-256 of the content, without the instants: equal for two snapshots that show the same thing. */
    public string $version;

    /**
     * @param list<RoomNow>      $rooms
     * @param list<Announcement> $announcements
     * @param ?Announcement      $takeover      an urgent announcement, which the screen shows alone
     */
    public function __construct(
        public Screen $screen,
        public DateTimeImmutable $generatedAt,
        public DateTimeImmutable $refreshAt,
        public array $rooms = [],
        public ?Coverage $coverage = null,
        public array $announcements = [],
        public ?Announcement $takeover = null,
    ) {
        $this->version = hash('sha256', json_encode($this->content(), \JSON_THROW_ON_ERROR));
    }

    /**
     * The snapshot as JSON values, for a data endpoint or a page of the application's own.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            ...$this->content(),
            'generatedAt' => $this->generatedAt->format(\DATE_ATOM),
            'refreshAt' => $this->refreshAt->format(\DATE_ATOM),
            'version' => $this->version,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function content(): array
    {
        $posts = static fn (array $posts): array => array_map(static fn (Post $post): array => $post->toArray(), $posts);

        return [
            'screen' => [
                'id' => $this->screen->id,
                'title' => $this->screen->title,
                'timeZone' => $this->screen->timeZone->getName(),
                'zones' => array_map(static fn (Zone $zone): string => $zone->value, $this->screen->zones),
            ],
            'takeover' => $this->takeover?->toArray(),
            'announcements' => array_map(static fn (Announcement $announcement): array => $announcement->toArray(), $this->announcements),
            'rooms' => array_map(static fn (RoomNow $room): array => $room->toArray(), $this->rooms),
            'onDuty' => $posts($this->coverage->underWay ?? []),
            'missing' => $posts($this->coverage->missing ?? []),
            'missingPlaces' => $this->coverage?->missingPlaces() ?? 0,
        ];
    }
}
