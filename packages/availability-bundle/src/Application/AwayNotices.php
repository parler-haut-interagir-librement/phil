<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Application;

use Phil\Availability\Exception\AvailabilityException;
use Phil\Availability\Forwarder;
use Phil\Availability\Holidays\Holiday;
use Phil\Reservation\Availability\AlwaysAvailable;
use Phil\Reservation\Exception\ReservationException;
use Phil\Reservation\Interval;
use Phil\ReservationBundle\Application\Reservations;
use Phil\ReservationBundle\Domain\Contract\ResourceRepository;
use Phil\ReservationBundle\Domain\Model\BookableResource;

/**
 * Why a request was refused, for the visitor, and whom to ask instead.
 */
final readonly class AwayNotices
{
    public function __construct(
        private ResourceRepository $resources,
        private StoredResourceHours $hours,
        private Forwarder $forwarder,
        private Reservations $reservations,
    ) {
    }

    /**
     * Null when neither an absence nor a holiday explains it: the resource is then full, closed, or does not exist. The
     * resource to ask instead is named only when it would accept the same request.
     */
    public function for(string $resourceId, Interval $asked, int $quantity = 1): ?AwayNotice
    {
        $resource = $this->resources->get($resourceId);

        if (!$resource instanceof BookableResource) {
            return null;
        }

        $hours = $this->hours->of($resource, new AlwaysAvailable(), $asked);
        $absences = $hours->absencesDuring($asked);
        $holidays = array_map(static fn (Holiday $holiday): string => $holiday->name, $hours->holidaysDuring($asked));

        if ([] === $absences && [] === $holidays) {
            return null;
        }

        $takenBy = [] === $absences ? null : $this->takenBy($resourceId, $asked, $quantity);

        return new AwayNotice($absences, array_values(array_unique($holidays)), $takenBy?->id, $takenBy?->name());
    }

    private function takenBy(string $resourceId, Interval $asked, int $quantity): ?BookableResource
    {
        $answer = $this->forwarder->answer($resourceId, $asked);

        if (null === $answer->takenBy || !$answer->isForwarded()) {
            return null;
        }

        try {
            $allowed = $this->reservations->check($answer->takenBy, $asked->start, $asked->end, $quantity)->allowed();
        } catch (ReservationException|AvailabilityException) {
            return null;
        }

        return $allowed ? $this->resources->get($answer->takenBy) : null;
    }
}
