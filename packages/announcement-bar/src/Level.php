<?php

declare(strict_types=1);

namespace Phil\AnnouncementBar;

/**
 * How pressing an announcement is. It decides which announcement a visitor sees first and how the bar is announced
 * to assistive technologies: an urgent one interrupts, the others wait to be read.
 */
enum Level: string
{
    /** News or a reminder: a sale, an opening, a new feature. */
    case Info = 'info';

    /** Something that may change what the visitor does: a delay, planned maintenance. */
    case Warning = 'warning';

    /** Something the visitor must know now: an outage, a cancellation, a safety notice. */
    case Urgent = 'urgent';

    /**
     * The ARIA role of the bar: `alert` for an urgent announcement, which screen readers speak at once, and `region`
     * for the others, a landmark the bar names with its label.
     */
    public function role(): string
    {
        return self::Urgent === $this ? 'alert' : 'region';
    }

    /**
     * Whether an announcement of this level comes before one of `$other` when both could be shown.
     */
    public function precedes(self $other): bool
    {
        return match ($this) {
            self::Urgent => self::Urgent !== $other,
            self::Warning => self::Info === $other,
            self::Info => false,
        };
    }
}
