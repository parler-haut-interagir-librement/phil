<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Infrastructure\Http;

use DateTimeImmutable;
use DateTimeZone;
use Phil\EquipmentRental\EquipmentCatalog;
use Phil\EquipmentRental\Exception\UnknownRental;
use Phil\EquipmentRental\RentalAvailability;
use Phil\Reservation\Interval;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * A month of an equipment, day by day: how many pieces are rented, in their turnaround and free.
 */
final readonly class CalendarController
{
    public const string ROUTE = 'phil_equipment_rental_calendar';

    public function __construct(
        private Pages $pages,
        private EquipmentCatalog $catalog,
        private RentalAvailability $availability,
        private DateTimeZone $timezone,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(Request $request, string $id): Response
    {
        $this->pages->denyUnlessCounter();

        try {
            $equipment = $this->catalog->equipment($id);
        } catch (UnknownRental $unknownRental) {
            throw new NotFoundHttpException(message: $unknownRental->getMessage(), previous: $unknownRental);
        }

        $month = $this->month($request->query->getString('month'));
        $next = $month->modify('first day of next month');

        return $this->pages->render('calendar', [
            'equipment' => $equipment,
            'month' => $month,
            'previous' => $month->modify('first day of last month'),
            'next' => $next,
            'days' => $this->availability->days($id, new Interval($month, $next)),
        ]);
    }

    /**
     * The first midnight of the month asked for, as `2027-02`; of the current one otherwise.
     */
    private function month(string $asked): DateTimeImmutable
    {
        $month = 1 === preg_match('/^20\d{2}-(?:0[1-9]|1[0-2])$/D', $asked) ? $asked : $this->clock->now()->setTimezone($this->timezone)->format('Y-m');

        return new DateTimeImmutable($month.'-01 00:00:00', $this->timezone);
    }
}
