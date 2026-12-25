<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Application\View;

use DateTimeImmutable;
use Phil\CarpoolBundle\Domain\Enum\Direction;
use Phil\CarpoolBundle\Domain\Enum\RequestStatus;
use Phil\CarpoolBundle\Domain\Enum\RideFeature;
use Phil\Money\Money;

/**
 * A ride as every participant of the event reads it: its neighbourhood, never its meeting point.
 */
final readonly class RideCard
{
    /**
     * @param DateTimeImmutable  $departsAt      in the time zone of the event
     * @param int                $seatsLeft      the seats nobody has yet
     * @param Money              $contribution   what each seat is asked for
     * @param list<RideFeature>  $features
     * @param string|null        $driver         the name of the driver, when the application gives names
     * @param int|null           $kilometersAway from the area searched, as the crow flies
     * @param bool               $mine           whether the reader drives it
     * @param RequestStatus|null $status         where the reader's own request stands
     */
    public function __construct(
        public string $id,
        public Direction $direction,
        public DateTimeImmutable $departsAt,
        public string $area,
        public int $kilometers,
        public int $seatsLeft,
        public Money $contribution,
        public array $features,
        public ?string $driver,
        public ?int $kilometersAway,
        public bool $mine,
        public ?RequestStatus $status,
    ) {
    }
}
