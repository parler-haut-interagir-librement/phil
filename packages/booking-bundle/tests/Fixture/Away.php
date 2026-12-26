<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Tests\Fixture;

use Override;
use Phil\BookingBundle\Application\Contract\AwayPeriods;
use Phil\BookingBundle\Domain\ValueObject\AwayPeriod;
use Phil\Reservation\Interval;

/**
 * The times away given, whatever the period asked, as a careless implementation answers.
 */
final class Away implements AwayPeriods
{
    /** @var list<AwayPeriod> */
    public array $periods = [];

    /** @var list<array{string, Interval}> what was asked */
    public array $asked = [];

    #[Override]
    public function during(string $resourceId, Interval $period): array
    {
        $this->asked[] = [$resourceId, $period];

        return $this->periods;
    }
}
