<?php

declare(strict_types=1);

namespace Phil\EventWeather\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use Phil\Almanac\Astronomy\SunTimes;
use Phil\Almanac\Astronomy\Twilight;
use Phil\Almanac\Place;
use Phil\EventWeather\Darkness;
use Phil\EventWeather\EventLocation;
use Phil\EventWeather\Exception\InvalidArgument;
use Phil\Geo\Coordinates;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Darkness::class)]
final class DarknessTest extends TestCase
{
    private const string MONTREAL = 'America/Toronto';

    private function montreal(): EventLocation
    {
        return new EventLocation(Coordinates::of(45.5017, -73.5673), 'CA');
    }

    private function at(string $moment, string $zone = self::MONTREAL): DateTimeImmutable
    {
        return new DateTimeImmutable($moment, new DateTimeZone($zone));
    }

    /**
     * The civil dusk the almanac gives Montréal on a date.
     */
    private function dusk(string $date, Twilight $twilight = Twilight::Civil): DateTimeImmutable
    {
        $dusk = SunTimes::on(new Place(45.5017, -73.5673, new DateTimeZone(self::MONTREAL)), $this->at($date.' 12:00'))->dusk($twilight);
        self::assertNotNull($dusk);

        return $dusk;
    }

    private function dawn(string $date): DateTimeImmutable
    {
        $dawn = SunTimes::on(new Place(45.5017, -73.5673, new DateTimeZone(self::MONTREAL)), $this->at($date.' 12:00'))->dawn();
        self::assertNotNull($dawn);

        return $dawn;
    }

    public function testTheMinutesOfAnEveningAfterTheCivilDusk(): void
    {
        $dusk = $this->dusk('2026-12-21');
        $darkness = Darkness::during($this->montreal(), $this->at('2026-12-21 15:00'), $this->at('2026-12-21 19:00'));

        self::assertSame('16:', $dusk->format('H:'), 'a winter dusk in Montréal');
        self::assertSame(240, $darkness->minutes);
        self::assertSame(intdiv($this->at('2026-12-21 19:00')->getTimestamp() - $dusk->getTimestamp(), 60), $darkness->minutesAfterDusk);
        self::assertEquals($dusk, $darkness->from);
    }

    public function testAnotherTwilightEndsLater(): void
    {
        $nautical = Darkness::during($this->montreal(), $this->at('2026-12-21 15:00'), $this->at('2026-12-21 19:00'), Twilight::Nautical);

        self::assertEquals($this->dusk('2026-12-21', Twilight::Nautical), $nautical->from);
        self::assertLessThan(Darkness::during($this->montreal(), $this->at('2026-12-21 15:00'), $this->at('2026-12-21 19:00'))->minutesAfterDusk, $nautical->minutesAfterDusk);
    }

    public function testAnEventInDaylightHasNoMinuteAfterDusk(): void
    {
        $darkness = Darkness::during($this->montreal(), $this->at('2026-12-21 12:00'), $this->at('2026-12-21 13:30'));

        self::assertSame([90, 0, null], [$darkness->minutes, $darkness->minutesAfterDusk, $darkness->from]);
    }

    public function testAnEventThatEndsAtDuskHasNoneEither(): void
    {
        $dusk = $this->dusk('2026-12-21');
        $darkness = Darkness::during($this->montreal(), $this->at('2026-12-21 12:00'), $dusk);

        self::assertSame([0, null], [$darkness->minutesAfterDusk, $darkness->from]);
    }

    public function testAMinuteIsCountedOnceItIsWhole(): void
    {
        $dusk = $this->dusk('2026-12-21');

        self::assertSame(0, Darkness::during($this->montreal(), $this->at('2026-12-21 12:00'), $dusk->modify('+59 seconds'))->minutesAfterDusk);
        self::assertSame(1, Darkness::during($this->montreal(), $this->at('2026-12-21 12:00'), $dusk->modify('+60 seconds'))->minutesAfterDusk);
    }

    public function testAnEventFromTheDawnIsDarkFromTheDusk(): void
    {
        $darkness = Darkness::during($this->montreal(), $this->dawn('2026-12-21'), $this->at('2026-12-21 20:00'));

        self::assertEquals($this->dusk('2026-12-21'), $darkness->from);
    }

    public function testAnEventAtNightIsDarkFromItsStart(): void
    {
        $darkness = Darkness::during($this->montreal(), $this->at('2026-12-21 23:00'), $this->at('2026-12-22 01:00'));

        self::assertSame([120, 120], [$darkness->minutes, $darkness->minutesAfterDusk]);
        self::assertEquals($this->at('2026-12-21 23:00'), $darkness->from);
    }

    public function testANightIsCountedUntilTheDawn(): void
    {
        $start = $this->at('2026-06-20 20:00');
        $end = $this->at('2026-06-21 08:00');
        $darkness = Darkness::during($this->montreal(), $start, $end);
        $dark = $this->dawn('2026-06-21')->getTimestamp() - $this->dusk('2026-06-20')->getTimestamp();

        self::assertSame(720, $darkness->minutes);
        self::assertSame(intdiv($dark, 60), $darkness->minutesAfterDusk);
        self::assertEquals($this->dusk('2026-06-20'), $darkness->from);
    }

    public function testEveryNightOfAWeekendIsCounted(): void
    {
        $start = $this->at('2026-12-18 18:00');
        $end = $this->at('2026-12-20 18:00');
        $darkness = Darkness::during($this->montreal(), $start, $end);
        $lit = 0;

        foreach (['2026-12-19', '2026-12-20'] as $date) {
            $lit += min($end->getTimestamp(), $this->dusk($date)->getTimestamp()) - $this->dawn($date)->getTimestamp();
        }

        self::assertSame(2_880, $darkness->minutes);
        self::assertSame(intdiv(2_880 * 60 - $lit, 60), $darkness->minutesAfterDusk);
        self::assertEquals($start, $darkness->from, 'the evening of Friday is dark already');
    }

    public function testTheMidnightSunHasNoDarkAndThePolarNightNoLight(): void
    {
        $svalbard = new EventLocation(Coordinates::of(78.2232, 15.6267), 'NO');
        $zone = 'Arctic/Longyearbyen';
        $summer = Darkness::during($svalbard, $this->at('2026-06-20 20:00', $zone), $this->at('2026-06-23 04:00', $zone));
        $winter = Darkness::during($svalbard, $this->at('2026-12-20 11:00', $zone), $this->at('2026-12-20 13:00', $zone));

        self::assertSame([3_360, 0, null], [$summer->minutes, $summer->minutesAfterDusk, $summer->from]);
        self::assertSame([120, 120], [$winter->minutes, $winter->minutesAfterDusk]);
        self::assertEquals($this->at('2026-12-20 11:00', $zone), $winter->from);
    }

    public function testAnEventWithoutDurationHasNoMinute(): void
    {
        $darkness = Darkness::during($this->montreal(), $this->at('2026-12-21 22:00'), $this->at('2026-12-21 22:00'));

        self::assertSame([0, 0, null], [$darkness->minutes, $darkness->minutesAfterDusk, $darkness->from]);
    }

    public function testAnEventIsReadOverAMonthAtMost(): void
    {
        self::assertSame(44_640, Darkness::during($this->montreal(), $this->at('2026-12-01 00:00'), $this->at('2027-01-01 00:00'))->minutes);

        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessageIsOrContains('The darkness of an event is read over 31 days at most.');

        Darkness::during($this->montreal(), $this->at('2026-12-01 00:00'), $this->at('2027-01-01 00:00:01'));
    }

    public function testAnEventEndsAfterItStarts(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessageIsOrContains('An event ends after it starts.');

        Darkness::during($this->montreal(), $this->at('2026-12-21 19:00'), $this->at('2026-12-21 18:59:59'));
    }

    public function testAnEventOutOfTheAlmanacsYearsIsRefused(): void
    {
        try {
            Darkness::during($this->montreal(), $this->at('3000-12-31 20:00'), $this->at('3000-12-31 22:00'));
            self::fail('The day after falls in 3001.');
        } catch (InvalidArgument $invalidArgument) {
            self::assertStringContainsString('3001', $invalidArgument->getMessage());
            self::assertNotNull($invalidArgument->getPrevious());
        }
    }

    public function testTheMidnightSunHasNoDuskWhenTheClocksGoForward(): void
    {
        $pole = new EventLocation(Coordinates::of(-90.0, 0.0), 'AQ');
        $zone = 'Antarctica/McMurdo';

        self::assertSame(0, Darkness::during($pole, $this->at('2026-09-26 12:00', $zone), $this->at('2026-09-28 12:00', $zone))->minutesAfterDusk);
    }
}
