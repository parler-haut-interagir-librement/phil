<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Tests\Fixture;

use Override;
use Phil\BookingBundle\Application\Contract\AppointmentCharges;
use Phil\BookingBundle\Domain\ValueObject\Charge;

final class RecordingCharges implements AppointmentCharges
{
    /** @var list<Charge> */
    public array $charges = [];

    #[Override]
    public function charge(Charge $charge): void
    {
        $this->charges[] = $charge;
    }
}
