<?php

declare(strict_types=1);

namespace Phil\ReservationBundle\Tests\Unit\Fixture;

use Override;
use Phil\Reservation\Contract\Availability;
use Phil\Reservation\Interval;
use Phil\ReservationBundle\Application\Contract\ResourceHours;
use Phil\ReservationBundle\Domain\Model\BookableResource;

/**
 * Closes every resource over one span, and records what it was asked.
 */
final class ClosedSpan implements ResourceHours
{
    /** @var list<array{string, Interval}> the resource and the period of each question */
    public array $asked = [];

    /** @var list<Availability> */
    public array $usual = [];

    public function __construct(
        private readonly Interval $closed,
    ) {
    }

    #[Override]
    public function of(BookableResource $resource, Availability $usual, Interval $period): Availability
    {
        $this->asked[] = [$resource->id, $period];
        $this->usual[] = $usual;

        return new readonly class($usual, $this->closed) implements Availability {
            public function __construct(
                private Availability $usual,
                private Interval $closed,
            ) {
            }

            #[Override]
            public function windows(Interval $period): array
            {
                return array_values(array_filter($this->usual->windows($period), fn (Interval $window): bool => !$window->overlaps($this->closed)));
            }
        };
    }
}
