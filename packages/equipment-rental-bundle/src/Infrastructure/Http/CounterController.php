<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Infrastructure\Http;

use DateInterval;
use Phil\EquipmentRental\RentalCounter;
use Phil\EquipmentRental\RentalStatus;
use Phil\EquipmentRentalBundle\Application\Contract\RentalDirectory;
use Phil\Reservation\Interval;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * What the counter has to do now: prepare, call back, settle; and the rentals by state.
 */
final readonly class CounterController
{
    public const string ROUTE = 'phil_equipment_rental_counter';

    public const string LIST_ROUTE = 'phil_equipment_rental_rentals';

    /** The rentals each part of the counter shows. */
    private const int SHOWN = 100;

    public function __construct(
        private Pages $pages,
        private RentalCounter $counter,
        private RentalDirectory $directory,
        private ClockInterface $clock,
        private int $perPage,
    ) {
    }

    public function counter(): Response
    {
        $this->pages->denyUnlessCounter();
        $now = $this->clock->now();

        return $this->pages->render('counter', [
            'prepare' => $this->counter->toPrepare(new Interval($now, $now->add(new DateInterval('PT24H'))), self::SHOWN),
            'overdue' => $this->counter->overdue(self::SHOWN),
            'settle' => $this->directory->toSettle(self::SHOWN),
            'now' => $now,
        ]);
    }

    public function rentals(Request $request): Response
    {
        $this->pages->denyUnlessCounter();
        $status = $request->query->getEnum('status', RentalStatus::class, RentalStatus::Out);
        $page = Pages::number($request);
        $rentals = $this->directory->withStatus($status, $this->perPage + 1, ($page - 1) * $this->perPage);

        return $this->pages->render('rentals', [
            'rentals' => \array_slice($rentals, 0, $this->perPage),
            'status' => $status,
            'statuses' => RentalStatus::cases(),
            'page' => $page,
            'more' => \count($rentals) > $this->perPage,
            'now' => $this->clock->now(),
        ]);
    }
}
