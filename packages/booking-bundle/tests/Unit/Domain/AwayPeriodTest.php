<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Tests\Unit\Domain;

use Phil\BookingBundle\Domain\Exception\InvalidDefinition;
use Phil\BookingBundle\Domain\ValueObject\AwayPeriod;
use Phil\BookingBundle\Tests\Fixture\World;
use Phil\Reservation\Interval;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AwayPeriod::class)]
final class AwayPeriodTest extends TestCase
{
    public function testItsNoteHasAtMost500Characters(): void
    {
        $interval = new Interval(World::at('2027-03-03 10:00'), World::at('2027-03-03 11:00'));

        self::assertNull(new AwayPeriod($interval)->publicNote);
        self::assertSame(str_repeat('é', 500), new AwayPeriod($interval, str_repeat('é', 500))->publicNote);

        $this->expectExceptionObject(InvalidDefinition::because('The public note of a time away has at most 500 characters.'));
        new AwayPeriod($interval, str_repeat('é', 501));
    }
}
