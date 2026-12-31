<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Tests\Unit;

use Phil\Availability\AbsenceReason;
use Phil\Availability\CalendarDays;
use Phil\Availability\Exception\AvailabilityException;
use Phil\Availability\Exception\InvalidAbsence;
use Phil\AvailabilityBundle\Domain\Exception\InvalidStoredValue;
use Phil\AvailabilityBundle\Domain\Model\ResourceProfile;
use Phil\AvailabilityBundle\Domain\Model\StoredAbsence;
use Phil\AvailabilityBundle\Domain\Model\StoredDate;
use Phil\AvailabilityBundle\Domain\ValueObject\AbsenceId;
use Phil\ReservationBundle\Domain\Model\BookableResource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(StoredAbsence::class)]
#[CoversClass(StoredDate::class)]
#[CoversClass(ResourceProfile::class)]
#[CoversClass(InvalidStoredValue::class)]
final class StoredModelsTest extends TestCase
{
    private BookableResource $ana;

    private BookableResource $bob;

    protected function setUp(): void
    {
        $this->ana = BookableResource::create('Ana', 1, 'America/Toronto');
        $this->bob = BookableResource::create('Bob', 1, 'Europe/Paris');
    }

    public function testAChangeTakesEverythingButTheIdentifier(): void
    {
        $id = AbsenceId::generate();
        $absence = StoredAbsence::of($id, $this->ana, CalendarDays::interval('2027-03-01', '2027-03-05', $this->ana->timezone()));
        $days = CalendarDays::interval('2027-04-01', '2027-04-02', $this->bob->timezone());
        $other = StoredAbsence::of(AbsenceId::generate(), $this->bob, $days, AbsenceReason::Leave, true, 'Public', 'Private', $this->ana);

        $absence->changeTo($other);

        self::assertSame($id, $absence->id());
        self::assertSame([$this->bob, AbsenceReason::Leave, true, 'Public', 'Private', $this->ana], [$absence->resource(), $absence->reason(), $absence->showsReason(), $absence->publicNote(), $absence->privateNote(), $absence->forwardTo()]);
        self::assertSame('2027-04-01T00:00:00+02:00 2027-04-03T00:00:00+02:00', $absence->interval()->start->format(\DATE_ATOM).' '.$absence->interval()->end->format(\DATE_ATOM));
        self::assertSame([$id->toString(), $this->bob->id, $this->ana->id, 'Private'], [$absence->toAbsence()->id, $absence->toAbsence()->resourceId, $absence->toAbsence()->forwardTo, $absence->toAbsence()->privateNote]);
        self::assertSame(1, $absence->version());
    }

    public function testAnAbsenceDoesNotForwardToWhoIsAway(): void
    {
        $this->expectException(InvalidAbsence::class);
        StoredAbsence::of(AbsenceId::generate(), $this->ana, CalendarDays::interval('2027-03-01', '2027-03-05', $this->ana->timezone()), forwardTo: $this->ana);
    }

    public function testTheHoursOfADate(): void
    {
        $date = StoredDate::of($this->ana, '2027-12-24', [[780, 1020], [540, 720]]);
        self::assertSame(['2027-12-24', $this->ana, [[540, 720], [780, 1020]]], [$date->day(), $date->resource(), $date->toException()->hours]);

        $date->change([[600, 660]]);
        self::assertSame([[600, 660]], $date->toException()->hours);

        $this->expectException(AvailabilityException::class);
        $date->change([[600, 660], [630, 700]]);
    }

    public function testTheHoursAreReadOnTheClockOfNoZone(): void
    {
        $zone = date_default_timezone_get();
        date_default_timezone_set('Pacific/Apia');

        try {
            // Apia had no December 30, 2011.
            self::assertSame('2011-12-30', StoredDate::of($this->ana, '2011-12-30', [])->day());
        } finally {
            date_default_timezone_set($zone);
        }
    }

    #[TestWith([''])]
    #[TestWith(['two words'])]
    #[TestWith(["tab\t"])]
    #[TestWith(["\x7F"])]
    #[TestWith(["\u{A0}space"])]
    #[TestWith(["\xFF"])]
    public function testAPersonThatIsNotAnIdentifier(string $person): void
    {
        $this->expectException(InvalidStoredValue::class);
        $this->expectExceptionMessageIsOrContains('1 to 255 characters');
        new ResourceProfile($this->ana)->linkTo($person);
    }

    public function testTheLongestPersonAndTheMostHolidays(): void
    {
        $profile = new ResourceProfile($this->ana);
        $person = str_repeat('é', 255);
        $profile->linkTo($person);
        self::assertSame($person, $profile->person());
        $profile->linkTo(null);
        self::assertNull($profile->person());

        $names = array_map(strval(...), range(1001, 1200));
        $profile->follow(['quebec', 'quebec', 'almanac'], $names);
        self::assertSame([['quebec', 'almanac'], $names], [$profile->calendars(), $profile->worked()]);
        $profile->follow([], ['Noël', 'Noël', 'Pâques']);
        self::assertSame([[], ['Noël', 'Pâques']], [$profile->calendars(), $profile->worked()]);

        try {
            $profile->linkTo($person.'é');
            self::fail('A person of 256 characters was kept.');
        } catch (InvalidStoredValue) {
        }

        $this->expectException(InvalidStoredValue::class);
        $profile->follow([], [...$names, '1201']);
    }
}
