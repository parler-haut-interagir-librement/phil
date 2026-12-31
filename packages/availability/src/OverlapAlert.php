<?php

declare(strict_types=1);

namespace Phil\Availability;

use Phil\Reservation\Booking;

/**
 * The bookings already accepted that an absence overlaps: someone must move, forward or cancel them. The library
 * cancels none.
 */
final readonly class OverlapAlert
{
    /**
     * @param non-empty-list<Booking> $bookings by start
     */
    private function __construct(
        public Absence $absence,
        public array $bookings,
    ) {
    }

    /**
     * The alert to raise when an absence is added or changed, or null when it overlaps no booking.
     *
     * @param iterable<Booking> $bookings the accepted bookings of the resource
     * @param ?Absence          $before   the absence before its change: the bookings it already overlapped, told once,
     *                                    are left out
     */
    public static function of(Absence $absence, iterable $bookings, ?Absence $before = null): ?self
    {
        $before = $before?->resourceId === $absence->resourceId ? $before : null;
        $met = [];

        foreach ($bookings as $booking) {
            if ($absence->during($booking->interval) && true !== $before?->during($booking->interval)) {
                $met[] = $booking;
            }
        }

        usort($met, static fn (Booking $one, Booking $other): int => $one->interval->from <=> $other->interval->from);

        return [] === $met ? null : new self($absence, $met);
    }

    /**
     * @return non-empty-list<string>
     */
    public function bookingIds(): array
    {
        return array_map(static fn (Booking $booking): string => $booking->id, $this->bookings);
    }
}
