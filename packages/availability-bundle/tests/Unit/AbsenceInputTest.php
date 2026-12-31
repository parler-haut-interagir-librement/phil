<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use Phil\Availability\AbsenceReason;
use Phil\Availability\CalendarDays;
use Phil\Availability\Exception\InvalidDay;
use Phil\AvailabilityBundle\Domain\Exception\InvalidStoredValue;
use Phil\AvailabilityBundle\Domain\Model\StoredAbsence;
use Phil\AvailabilityBundle\Domain\ValueObject\AbsenceId;
use Phil\AvailabilityBundle\Infrastructure\Form\AbsenceInput;
use Phil\Reservation\Exception\InvalidInterval;
use Phil\Reservation\Interval;
use Phil\ReservationBundle\Domain\Model\BookableResource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AbsenceInput::class)]
#[CoversClass(StoredAbsence::class)]
final class AbsenceInputTest extends TestCase
{
    private DateTimeZone $zone;

    private BookableResource $ana;

    protected function setUp(): void
    {
        $this->zone = new DateTimeZone('America/Toronto');
        $this->ana = BookableResource::create('Ana', 1, 'America/Toronto');
    }

    public function testWholeDaysUnlessATimeIsGiven(): void
    {
        $input = $this->input('2027-03-13', null, '2027-03-14', null);
        $draft = $input->draft($this->zone);

        // The clock goes forward on the 14th: 47 hours.
        self::assertSame(47 * 3600, $draft->interval->seconds());
        self::assertSame($this->ana->id, $draft->resourceId);

        $input->startTime = '13:30';
        self::assertSame('2027-03-13 13:30', $input->draft($this->zone)->interval->start->format('Y-m-d H:i'));
        self::assertSame('2027-03-15 00:00', $input->draft($this->zone)->interval->end->format('Y-m-d H:i'));
    }

    public function testTheDaysAndTheTimesInTheWrongOrder(): void
    {
        try {
            $this->input('2027-03-14', null, '2027-03-13', null)->draft($this->zone);
            self::fail('The last day comes first.');
        } catch (InvalidDay) {
        }

        $this->expectException(InvalidInterval::class);
        $this->input('2027-03-14', '15:00', '2027-03-14', '14:00')->draft($this->zone);
    }

    public function testTheFormGivesBackWhatWasKept(): void
    {
        $days = StoredAbsence::of(AbsenceId::generate(), $this->ana, CalendarDays::interval('2027-03-01', '2027-03-05', $this->zone), AbsenceReason::Sickness, false, 'Back on Monday', 'Surgery');
        $input = AbsenceInput::of($days);

        self::assertSame(['2027-03-01', null, '2027-03-05', null], [$input->firstDay, $input->startTime, $input->lastDay, $input->endTime]);
        self::assertEquals($days->interval(), $input->draft($this->zone, $days)->interval);

        // The second 01:30 of the day the clock is put back stays the second.
        $second = new Interval(new DateTimeImmutable('2027-11-07T06:30:00Z'), new DateTimeImmutable('2027-11-07T20:00:00Z'));
        $kept = StoredAbsence::of(AbsenceId::generate(), $this->ana, $second);
        self::assertSame($second->from, AbsenceInput::of($kept)->draft($this->zone, $kept)->interval->from);
    }

    /**
     * Whoever may not read the reason changes the rest without learning nor losing it.
     */
    public function testAHiddenReasonStaysAsItWas(): void
    {
        $kept = StoredAbsence::of(AbsenceId::generate(), $this->ana, CalendarDays::interval('2027-03-01', '2027-03-05', $this->zone), AbsenceReason::Sickness);
        $input = $this->input('2027-03-01', null, '2027-03-06', null);
        $input->showsReason = true;

        $draft = $input->draft($this->zone, $kept, false);

        self::assertSame([AbsenceReason::Sickness, false], [$draft->reason, $draft->showsReason]);
    }

    public function testAPublicNoteFitsThePagesThatShowIt(): void
    {
        $days = CalendarDays::interval('2027-03-01', '2027-03-05', $this->zone);
        self::assertSame(500, mb_strlen((string) StoredAbsence::of(AbsenceId::generate(), $this->ana, $days, publicNote: str_repeat('é', 500))->publicNote()));

        $this->expectException(InvalidStoredValue::class);
        StoredAbsence::of(AbsenceId::generate(), $this->ana, $days, publicNote: str_repeat('é', 501));
    }

    public function testTheLineBreaksOfAForm(): void
    {
        self::assertSame("one\ntwo", AbsenceInput::text(" one\r\ntwo\r\n"));
        self::assertNull(AbsenceInput::text(" \r\n"));
    }

    private function input(string $first, ?string $start, string $last, ?string $end): AbsenceInput
    {
        $input = new AbsenceInput();
        $input->resource = $this->ana->id;
        [$input->firstDay, $input->startTime, $input->lastDay, $input->endTime] = [$first, $start, $last, $end];

        return $input;
    }
}
