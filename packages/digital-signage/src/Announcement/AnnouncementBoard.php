<?php

declare(strict_types=1);

namespace Phil\DigitalSignage\Announcement;

use DateTimeImmutable;
use Phil\DigitalSignage\Instants;

/**
 * The announcements a screen shows at one instant: the urgent ones first, then the most recent.
 */
final class AnnouncementBoard
{
    /**
     * @param iterable<Announcement> $announcements
     *
     * @return list<Announcement>
     */
    public static function shownAt(iterable $announcements, string $screen, DateTimeImmutable $now): array
    {
        $shown = [];

        foreach ($announcements as $announcement) {
            if ($announcement->isShownAt($screen, $now)) {
                $shown[] = $announcement;
            }
        }

        usort($shown, static fn (Announcement $a, Announcement $b): int => [Priority::Normal === $a->priority, $b->startsAt?->getTimestamp() ?? \PHP_INT_MIN, $a->id]
            <=> [Priority::Normal === $b->priority, $a->startsAt?->getTimestamp() ?? \PHP_INT_MIN, $b->id]);

        return $shown;
    }

    /**
     * The first instant after $now when an announcement of the screen starts or ends.
     *
     * @param iterable<Announcement> $announcements
     */
    public static function nextChangeAfter(iterable $announcements, string $screen, DateTimeImmutable $now): ?DateTimeImmutable
    {
        $instants = [];

        foreach ($announcements as $announcement) {
            if ([] === $announcement->screens || \in_array($screen, $announcement->screens, true)) {
                $instants[] = $announcement->startsAt;
                $instants[] = $announcement->endsAt;
            }
        }

        return Instants::firstAfter($instants, $now);
    }
}
