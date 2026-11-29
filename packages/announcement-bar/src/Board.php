<?php

declare(strict_types=1);

namespace Phil\AnnouncementBar;

use Countable;
use DateTimeImmutable;
use Phil\AnnouncementBar\Exception\InvalidPlacement;

/**
 * The announcements of a site, in the order the editors set: each one is placed before or after another, never by a
 * number. The bar shows one announcement at a time, the first a visitor may see among the most pressing ones: an
 * urgent announcement comes before a warning, a warning before news, and within a level the board's order decides.
 *
 * The application builds the board from its storage for a request, or keeps it in a cache it expires at
 * `nextChange()`; the board holds nothing else, so a long-running worker serves any number of sites.
 */
final class Board implements Countable
{
    /** The most announcements a board holds, which bounds every choice to one pass over them. */
    public const int MAX_ANNOUNCEMENTS = 500;

    /** @var array<int|string, Announcement> by identifier, in the board's order; PHP turns an identifier of digits such as `42` into an integer key */
    private array $announcements = [];

    /**
     * @param iterable<Announcement> $announcements in the board's order
     *
     * @throws InvalidPlacement when an identifier appears twice or there are too many announcements
     */
    public function __construct(iterable $announcements = [])
    {
        foreach ($announcements as $announcement) {
            $this->add($announcement);
        }
    }

    /**
     * Adds an announcement before or after another, or at the end when neither is given.
     *
     * @throws InvalidPlacement when the board already holds the identifier or is full, both places are given, or the
     *                          announcement to place it against is unknown
     */
    public function add(Announcement $announcement, ?string $before = null, ?string $after = null): void
    {
        if (isset($this->announcements[$announcement->id])) {
            throw InvalidPlacement::because(\sprintf('The board already holds the announcement "%s".', $announcement->id));
        }

        if (\count($this->announcements) >= self::MAX_ANNOUNCEMENTS) {
            throw InvalidPlacement::because(\sprintf('A board holds at most %d announcements.', self::MAX_ANNOUNCEMENTS));
        }

        $this->place($announcement, $before, $after);
    }

    /**
     * Replaces an announcement by its edited version, in its place.
     *
     * @throws InvalidPlacement when the board does not hold its identifier
     */
    public function replace(Announcement $announcement): void
    {
        $this->get($announcement->id);
        $this->announcements[$announcement->id] = $announcement;
    }

    /**
     * Moves an announcement before or after another, or to the end when neither is given.
     *
     * @throws InvalidPlacement when an identifier is unknown, both places are given, or the announcement is placed
     *                          against itself
     */
    public function move(string $id, ?string $before = null, ?string $after = null): void
    {
        $announcement = $this->get($id);

        if ($id === $before || $id === $after) {
            throw InvalidPlacement::because(\sprintf('The announcement "%s" cannot be placed against itself.', $id));
        }

        $this->check($before, $after);
        unset($this->announcements[$id]);
        $this->place($announcement, $before, $after);
    }

    /**
     * @throws InvalidPlacement when the board does not hold the identifier
     */
    public function remove(string $id): void
    {
        $this->get($id);
        unset($this->announcements[$id]);
    }

    public function has(string $id): bool
    {
        return isset($this->announcements[$id]);
    }

    /**
     * @throws InvalidPlacement when the board does not hold the identifier
     */
    public function get(string $id): Announcement
    {
        return $this->announcements[$id] ?? throw InvalidPlacement::because(\sprintf('The board holds no announcement "%s".', $id));
    }

    /**
     * @return list<Announcement> in the board's order
     */
    public function all(): array
    {
        return array_values($this->announcements);
    }

    public function count(): int
    {
        return \count($this->announcements);
    }

    /**
     * The announcement the bar shows to `$visitor` at `$now`: the first they may see of the most pressing level, or
     * null when there is none.
     */
    public function select(Visitor $visitor, DateTimeImmutable $now): ?Announcement
    {
        $selected = null;

        foreach ($this->announcements as $announcement) {
            if ((null === $selected || $announcement->level->precedes($selected->level)) && $announcement->isShownTo($visitor, $now)) {
                $selected = $announcement;
            }
        }

        return $selected;
    }

    /**
     * Every announcement `$visitor` may see at `$now`, the most pressing levels first and the board's order within a
     * level, for an application that lists them, on a page of notices for instance.
     *
     * @return list<Announcement>
     */
    public function shown(Visitor $visitor, DateTimeImmutable $now): array
    {
        $shown = array_filter($this->announcements, static fn (Announcement $announcement): bool => $announcement->isShownTo($visitor, $now));

        // usort numbers the result from 0; a negative result puts the announcement `$a` first.
        usort($shown, static fn (Announcement $a, Announcement $b): int => $b->level->precedes($a->level) <=> $a->level->precedes($b->level));

        return $shown;
    }

    /**
     * The next instant after `$now` at which an announcement starts or ends, when what the board shows may change: a
     * page cached with the bar expires then. Null when no start or end is ahead.
     */
    public function nextChange(DateTimeImmutable $now): ?DateTimeImmutable
    {
        $ahead = [];

        foreach ($this->announcements as $announcement) {
            foreach ([$announcement->startsAt, $announcement->endsAt] as $instant) {
                if (null !== $instant && $now < $instant) {
                    $ahead[] = $instant;
                }
            }
        }

        return [] === $ahead ? null : min($ahead);
    }

    /**
     * @throws InvalidPlacement when both places are given or the announcement to place against is unknown
     */
    private function check(?string $before, ?string $after): void
    {
        if (null !== $before && null !== $after) {
            throw InvalidPlacement::because('An announcement is placed before another or after another, not both.');
        }

        foreach ([$before, $after] as $reference) {
            if (null !== $reference) {
                $this->get($reference);
            }
        }
    }

    private function place(Announcement $announcement, ?string $before, ?string $after): void
    {
        $this->check($before, $after);

        if (null === $before && null === $after) {
            $this->announcements[$announcement->id] = $announcement;
        } else {
            $placed = [];

            foreach ($this->announcements as $id => $current) {
                if ($before === (string) $id) {
                    $placed[$announcement->id] = $announcement;
                }

                $placed[$id] = $current;

                if ($after === (string) $id) {
                    $placed[$announcement->id] = $announcement;
                }
            }

            $this->announcements = $placed;
        }
    }
}
