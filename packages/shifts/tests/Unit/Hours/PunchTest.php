<?php

declare(strict_types=1);

namespace Phil\Shifts\Tests\Unit\Hours;

use DateTimeImmutable;
use DateTimeZone;
use Phil\Shifts\Exception\InvalidShift;
use Phil\Shifts\Hours\LocalTime;
use Phil\Shifts\Hours\Occurrence;
use Phil\Shifts\Hours\Punch;
use Phil\Shifts\Shift\Shift;
use Phil\Shifts\Shift\ShiftKind;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Punch::class)]
final class PunchTest extends TestCase
{
    private DateTimeZone $toronto;

    protected function setUp(): void
    {
        $this->toronto = new DateTimeZone('America/Toronto');
    }

    public function testARelayDuringTheRepeatedHourCountsTheMinutesElapsed(): void
    {
        // From midnight to 3:00 on 2026-11-01, when 1:00 to 2:00 is lived twice: 4 hours.
        $relay = $this->shift('relay', '2026-11-01 00:00', '2026-11-01 03:00');
        self::assertSame(240, $relay->minutes);

        $ninety = Punch::at($relay, 'ada', $this->toronto, '01:15', '01:45', Occurrence::Earlier, Occurrence::Later);
        self::assertSame(90, $ninety->minutes());
        self::assertSame('2026-11-01 01:15 -04:00', LocalTime::format($ninety->clockedIn, $this->toronto));
        self::assertSame('2026-11-01 01:45 -05:00', LocalTime::format($ninety->clockedOut, $this->toronto));
        self::assertSame(Occurrence::Later, LocalTime::occurrenceOf($ninety->clockedOut, $this->toronto));

        $corrected = Punch::at($relay, 'ada', $this->toronto, '01:15', '01:45');
        self::assertSame(30, $corrected->minutes());
        self::assertSame(Occurrence::Earlier, LocalTime::occurrenceOf($corrected->clockedOut, $this->toronto));

        self::assertSame(60, Punch::at($relay, 'ada', $this->toronto, '01:15', '01:15', Occurrence::Earlier, Occurrence::Later)->minutes());
        self::assertSame(30, Punch::at($relay, 'ada', $this->toronto, '01:15', '01:45', Occurrence::Later, Occurrence::Later)->minutes());
        self::assertSame(240, Punch::at($relay, 'ada', $this->toronto, '00:00', '03:00')->minutes());
    }

    public function testAPunchAfterMidnightBelongsToTheShiftThatStartedTheEveningBefore(): void
    {
        $desk = $this->shift('night-desk', '2026-11-27 22:00', '2026-11-28 02:00');

        $before = Punch::at($desk, 'ada', $this->toronto, '22:00', '00:15');
        $after = Punch::at($desk, 'ada', $this->toronto, '00:45', '02:00');
        $early = Punch::at($desk, 'ada', $this->toronto, '21:45', '22:30');
        $late = Punch::at($desk, 'ada', $this->toronto, '01:30', '02:20');

        self::assertSame('2026-11-27 22:00 -05:00', LocalTime::format($before->clockedIn, $this->toronto));
        self::assertSame('2026-11-28 00:15 -05:00', LocalTime::format($before->clockedOut, $this->toronto));
        self::assertSame(135, $before->minutes());
        self::assertSame('2026-11-28 00:45 -05:00', LocalTime::format($after->clockedIn, $this->toronto));
        self::assertSame(75, $after->minutes());
        self::assertSame('2026-11-27 21:45 -05:00', LocalTime::format($early->clockedIn, $this->toronto));
        self::assertSame(45, $early->minutes());
        self::assertSame('2026-11-28 01:30 -05:00', LocalTime::format($late->clockedIn, $this->toronto));
        self::assertSame('night-desk', $after->shiftId);
        self::assertSame('ada', $after->volunteer);
        self::assertSame(1440, Punch::at($desk, 'ada', $this->toronto, '22:00', '22:00')->minutes());
    }

    public function testAPunchOnADayShiftFallsOnItsDay(): void
    {
        $day = $this->shift('day', '2026-11-28 08:00', '2026-11-28 20:00');

        self::assertSame('2026-11-28 19:00 -05:00', LocalTime::format(Punch::at($day, 'ada', $this->toronto, '19:00', '21:00')->clockedIn, $this->toronto));
        self::assertSame('2026-11-28 07:00 -05:00', LocalTime::format(Punch::at($day, 'ada', $this->toronto, '07:00', '09:00')->clockedIn, $this->toronto));
        self::assertSame('2026-11-28 08:00 -05:00', LocalTime::format(Punch::at($day, 'ada', $this->toronto, '08:00', '09:00')->clockedIn, $this->toronto));
        self::assertSame('2026-11-28 20:00 -05:00', LocalTime::format(Punch::at($day, 'ada', $this->toronto, '20:00', '21:00')->clockedIn, $this->toronto));
        self::assertSame('2026-11-28 07:59 -05:00', LocalTime::format(Punch::at($day, 'ada', $this->toronto, '07:59', '09:00')->clockedIn, $this->toronto));
    }

    public function testAPunchFallsOnTheDayNearestItsShift(): void
    {
        $day = $this->shift('day', '2026-11-28 10:00', '2026-11-28 11:00');

        self::assertSame('2026-11-27 23:00 -05:00', LocalTime::format(Punch::at($day, 'ada', $this->toronto, '23:00', '23:30')->clockedIn, $this->toronto));
        self::assertSame('2026-11-27 22:31 -05:00', LocalTime::format(Punch::at($day, 'ada', $this->toronto, '22:31', '23:30')->clockedIn, $this->toronto));
        self::assertSame('2026-11-28 22:30 -05:00', LocalTime::format(Punch::at($day, 'ada', $this->toronto, '22:30', '23:30')->clockedIn, $this->toronto));
        self::assertSame('2026-11-28 22:29 -05:00', LocalTime::format(Punch::at($day, 'ada', $this->toronto, '22:29', '23:30')->clockedIn, $this->toronto));
    }

    public function testATimeInTheSkippedHourIsRefused(): void
    {
        $spring = $this->shift('spring', '2026-03-08 01:00', '2026-03-08 04:00');
        self::assertSame(120, $spring->minutes);
        self::assertSame(60, Punch::at($spring, 'ada', $this->toronto, '01:30', '03:30')->minutes());

        try {
            Punch::at($spring, 'ada', $this->toronto, '02:30', '03:30');
            self::fail('A punch in at a time that did not exist was taken.');
        } catch (InvalidShift $invalidShift) {
            self::assertSame('The time is skipped in the time zone that day, when the clocks spring forward.', $invalidShift->getMessage());
        }

        $this->expectExceptionObject(InvalidShift::because('The time is skipped in the time zone that day, when the clocks spring forward.'));
        Punch::at($spring, 'ada', $this->toronto, '01:30', '02:30');
    }

    public function testAMalformedTimeIsNamed(): void
    {
        $this->expectExceptionObject(InvalidShift::because('A time is written HH:MM, from 00:00 to 23:59.'));
        Punch::at($this->shift('day', '2026-11-28 10:00', '2026-11-28 11:00'), 'ada', $this->toronto, '9:00', '10:00');
    }

    public function testTheBoundsOfAPunch(): void
    {
        $in = new DateTimeImmutable('2026-11-28T10:00:00-05:00');

        $punch = new Punch('desk', 'ada', $in, $in->modify('+1 minute'));
        self::assertSame(1, $punch->minutes());
        self::assertSame('2026-11-28T15:00:00+00:00', $punch->clockedIn->format('c'));
        self::assertSame('UTC', $punch->clockedOut->getTimezone()->getName());
        self::assertSame(1440, new Punch('desk', 'ada', $in, $in->modify('+1440 minutes'))->minutes());
        self::assertSame(1, new Punch('desk', 'ada', $in, $in->modify('+119 seconds'))->minutes());

        foreach ([['+59 seconds'], ['+0 seconds'], ['-1 minute'], ['+1441 minutes']] as [$length]) {
            try {
                new Punch('desk', 'ada', $in, $in->modify($length));
                self::fail('A punch of '.$length.' was taken.');
            } catch (InvalidShift $refused) {
                self::assertSame('A punch ends 1 to 1,440 minutes after it starts.', $refused->getMessage());
            }
        }

        foreach ([['Desk', 'ada'], ['desk', ' ada']] as [$shift, $volunteer]) {
            try {
                new Punch($shift, $volunteer, $in, $in->modify('+1 hour'));
                self::fail('A punch with a malformed identifier was taken.');
            } catch (InvalidShift) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testTheMinutesCoveredCountEachMinuteOnce(): void
    {
        $at = static fn (string $from, string $to): Punch => new Punch('desk', 'ada', new DateTimeImmutable('2026-11-28T'.$from.':00Z'), new DateTimeImmutable('2026-11-28T'.$to.':00Z'));

        self::assertSame(0, Punch::covered([]));
        self::assertSame(60, Punch::covered([$at('10:00', '11:00')]));
        self::assertSame(90, Punch::covered([$at('10:30', '11:30'), $at('10:00', '11:00')]));
        self::assertSame(120, Punch::covered([$at('10:30', '12:00'), $at('10:00', '11:00')]));
        self::assertSame(120, Punch::covered([$at('10:00', '12:00'), $at('10:30', '11:00')]));
        self::assertSame(120, Punch::covered([$at('10:00', '11:00'), $at('11:00', '12:00')]));
        self::assertSame(120, Punch::covered([$at('13:00', '14:00'), $at('10:00', '11:00'), $at('10:00', '11:00')]));
        self::assertSame(1, Punch::covered([new Punch('desk', 'ada', new DateTimeImmutable('2026-11-28T10:00:00Z'), new DateTimeImmutable('2026-11-28T10:01:30Z'))]));
        self::assertSame(2, Punch::covered([
            new Punch('desk', 'ada', new DateTimeImmutable('2026-11-28T10:00:00Z'), new DateTimeImmutable('2026-11-28T10:01:30Z')),
            new Punch('desk', 'ada', new DateTimeImmutable('2026-11-28T10:01:00Z'), new DateTimeImmutable('2026-11-28T10:02:00Z')),
        ]));
    }

    private function shift(string $id, string $from, string $to): Shift
    {
        return new Shift($id, 'Desk', ShiftKind::Fixed, new DateTimeImmutable($from, $this->toronto), new DateTimeImmutable($to, $this->toronto));
    }
}
