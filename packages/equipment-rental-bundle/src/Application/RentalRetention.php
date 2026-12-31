<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Application;

use DateInterval;
use Phil\EquipmentRental\Rental;
use Phil\EquipmentRental\RentalDesk;
use Phil\EquipmentRentalBundle\Event\PhotosForgotten;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Removes the rentals closed and settled longer ago than the application keeps them.
 */
final readonly class RentalRetention
{
    /** The rentals removed at once. */
    private const int BATCH = 500;

    /**
     * @param int $keepDays how long a rental is kept once closed, 30 days at least
     */
    public function __construct(
        private RentalDesk $desk,
        private ClockInterface $clock,
        private int $keepDays = 365,
        private ?EventDispatcherInterface $events = null,
    ) {
    }

    /**
     * @return int how many rentals were removed
     */
    public function forget(): int
    {
        // Hours rather than days: a change of clocks would make 30 days of the calendar shorter than the library takes.
        $before = $this->clock->now()->sub(new DateInterval(\sprintf('PT%dH', $this->keepDays * 24)));
        $removed = 0;

        do {
            $rentals = $this->desk->forget($before, self::BATCH);
            $removed += \count($rentals);
            $photos = array_merge(...array_map($this->photos(...), $rentals));

            if ([] !== $photos) {
                $this->events?->dispatch(new PhotosForgotten($photos));
            }
        } while (self::BATCH === \count($rentals));

        return $removed;
    }

    /**
     * @return list<string>
     */
    private function photos(Rental $rental): array
    {
        $photos = [];

        foreach ([...$rental->handed, ...$rental->returned] as $piece) {
            array_push($photos, ...$piece->evidence->photos);
        }

        return $photos;
    }
}
