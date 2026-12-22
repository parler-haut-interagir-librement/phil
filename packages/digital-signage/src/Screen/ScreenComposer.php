<?php

declare(strict_types=1);

namespace Phil\DigitalSignage\Screen;

use DateInterval;
use DateTimeImmutable;
use Phil\DigitalSignage\Announcement\AnnouncementBoard;
use Phil\DigitalSignage\Announcement\Priority;
use Phil\DigitalSignage\Coverage\CoverageBoard;
use Phil\DigitalSignage\Programme\NowAndNext;
use Phil\DigitalSignage\Programme\Programme;
use Psr\Clock\ClockInterface;

/**
 * Makes the snapshot of a screen from the sources of its zones, asking only the sources its zones need.
 *
 * The urgent announcements are read for every screen, whatever its zones, since one takes the screen over.
 */
final readonly class ScreenComposer
{
    /** A screen asks again at least this often, even when nothing it knows of is due to change. */
    public const int MAX_REFRESH_SECONDS = 300;

    public const int MAX_ANNOUNCEMENTS = 3;

    public function __construct(
        private ClockInterface $clock,
        private ?ProgrammeSource $programmes = null,
        private ?PostSource $posts = null,
        private ?AnnouncementSource $announcements = null,
    ) {
    }

    public function compose(Screen $screen): Snapshot
    {
        $now = $this->clock->now();
        $changes = [$now->add(new DateInterval(\sprintf('PT%dS', self::MAX_REFRESH_SECONDS)))];
        $rooms = [];
        $coverage = null;
        $shown = [];
        $programme = $screen->shows(Zone::Programme) ? $this->programmes?->programme() : null;

        if ($programme instanceof Programme) {
            $rooms = NowAndNext::of($programme, $now, $screen->rooms);
            $changes[] = $programme->nextChangeAfter($now);
        }

        if ($this->posts instanceof PostSource && ($screen->shows(Zone::OnDuty) || $screen->shows(Zone::MissingShifts))) {
            $posts = [...$this->posts->posts($now, $now->add(new DateInterval(\sprintf('PT%dM', $screen->lookAheadMinutes))))];
            $coverage = CoverageBoard::at($posts, $now, $screen->lookAheadMinutes);
            $changes[] = CoverageBoard::nextChangeAfter($posts, $now, $screen->lookAheadMinutes);
        }

        if ($this->announcements instanceof AnnouncementSource) {
            $announcements = [...$this->announcements->announcements($now)];
            $shown = AnnouncementBoard::shownAt($announcements, $screen->id, $now);
            $changes[] = AnnouncementBoard::nextChangeAfter($announcements, $screen->id, $now);
        }

        $takeover = Priority::Urgent === ($shown[0] ?? null)?->priority ? $shown[0] : null;

        return new Snapshot(
            $screen,
            $now,
            min(array_filter($changes, static fn (?DateTimeImmutable $change): bool => $change instanceof DateTimeImmutable)),
            $rooms,
            $coverage,
            $screen->shows(Zone::Announcements) ? \array_slice($shown, 0, self::MAX_ANNOUNCEMENTS) : [],
            $takeover,
        );
    }
}
