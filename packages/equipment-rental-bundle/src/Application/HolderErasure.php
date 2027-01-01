<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Application;

use Phil\EquipmentRentalBundle\Application\Contract\RenterRecords;
use Phil\EquipmentRentalBundle\Event\PhotosForgotten;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Erases a person from their rentals. A rental whose pieces are out, or whose deposit or fees are not settled, keeps its
 * person: it is marked, and `eraseWaiting()` finishes once it is settled.
 */
final readonly class HolderErasure
{
    /** The holder of a rental that forgot its person. */
    public const string ERASED = 'erased';

    /** The rentals read at once. */
    private const int BATCH = 500;

    public function __construct(
        private RenterRecords $records,
        private ?EventDispatcherInterface $events = null,
    ) {
    }

    public function erase(string $holder): ErasedRentals
    {
        if (self::ERASED === $holder) {
            return new ErasedRentals(0, 0);
        }

        $this->records->markForgotten($holder);
        $marked = $this->records->waiting($holder);

        // Those another request marked are ready as well: forgetting them now changes nothing for them.
        do {
            $done = $this->eraseWaiting(self::BATCH);
        } while (self::BATCH === $done);

        $waiting = $this->records->waiting($holder);

        return new ErasedRentals(max(0, $marked - $waiting), $waiting);
    }

    /**
     * Forgets the persons marked whose rentals are settled since; run it every day.
     *
     * @return int how many rentals forgot their person, at most `$limit`
     */
    public function eraseWaiting(int $limit = self::BATCH): int
    {
        $photos = [];
        $erased = 0;

        foreach ($this->records->ready($limit) as $rental) {
            $forgotten = $this->records->forget($rental);

            if (null !== $forgotten) {
                array_push($photos, ...$forgotten);
                ++$erased;
            }
        }

        if ([] !== $photos) {
            $this->events?->dispatch(new PhotosForgotten($photos));
        }

        return $erased;
    }
}
