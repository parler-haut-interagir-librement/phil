<?php

declare(strict_types=1);

namespace Phil\Availability\Tests\Unit\Holidays;

use DateTimeZone;
use Phil\Almanac\Almanac;
use Phil\Almanac\Definition;
use Phil\Almanac\Rule\RuleParser;
use Phil\Availability\Exception\InvalidDay;
use Phil\Availability\Holidays\AlmanacHolidays;
use Phil\Availability\Holidays\Holiday;
use Phil\Availability\Tests\Support\Time;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(AlmanacHolidays::class)]
final class AlmanacHolidaysTest extends TestCase
{
    /**
     * @param list<string>|null $tags
     *
     * @return list<string>
     */
    private function read(Definition $definition, string $first, string $last, ?DateTimeZone $zone = null, ?array $tags = null): array
    {
        $zone ??= Time::toronto();

        return array_map(
            static fn (Holiday $holiday): string => $holiday->key.' '.$holiday->firstDay.' to '.$holiday->lastDay(),
            AlmanacHolidays::between(new Almanac([$definition], $zone), $first, $last, $zone, $tags),
        );
    }

    public function testAHolidayKeepsItsKeyFromOneYearToTheNext(): void
    {
        self::assertSame(
            ['good-friday 2027-03-26 to 2027-03-26', 'good-friday 2028-04-14 to 2028-04-14'],
            $this->read(new Definition('good-friday', 'Good Friday', RuleParser::parse('easter - 2 days')), '2027-01-01', '2028-12-31'),
        );
    }

    public function testBothBoundsAreIncluded(): void
    {
        $day = new Definition('canada-day', 'Canada Day', RuleParser::parse('07-01'));

        self::assertCount(1, $this->read($day, '2027-07-01', '2027-07-01'));
        self::assertSame([], $this->read($day, '2027-06-01', '2027-06-30'));
        self::assertSame([], $this->read($day, '2027-07-02', '2027-07-31'));
    }

    public function testOnlyTheDatesWithATagAreKept(): void
    {
        $day = new Definition('canada-day', 'Canada Day', RuleParser::parse('07-01'), tags: ['closed']);

        self::assertCount(1, $this->read($day, '2027-01-01', '2027-12-31', tags: ['closed', 'other']));
        self::assertSame([], $this->read($day, '2027-01-01', '2027-12-31', tags: ['other']));
    }

    public function testAHolidayOfSeveralDaysStartedBeforeThePeriodIsWhole(): void
    {
        $break = new Definition('break', 'Winter break', RuleParser::parse('12-24'), days: 10);

        self::assertSame(['break 2026-12-24 to 2027-01-02'], $this->read($break, '2027-01-02', '2027-01-31'));
        self::assertSame([], $this->read($break, '2027-01-03', '2027-01-31'));
    }

    /**
     * From the first time of a day without midnight to the midnight of the last, there are fewer than two days of
     * 24 hours.
     */
    public function testTheLastDayCountsWhenTheFirstHasNoMidnight(): void
    {
        $days = new Definition('days', 'Days', RuleParser::parse('11-04'), RuleParser::parse('11-06'));

        self::assertSame(['days 2018-11-04 to 2018-11-06'], $this->read($days, '2018-11-01', '2018-11-30', new DateTimeZone('America/Sao_Paulo')));
    }

    #[DataProvider('clocks')]
    public function testAnInstantOfTheSkyClosesItsDayOnTheClockGiven(string $zone, string $day): void
    {
        // The full moon of September 2027 is on the 15th at about 23:03 UTC.
        $moon = new Definition('moon', 'Full moon', RuleParser::parse('full moon'), allDay: false);

        self::assertSame(['moon '.$day.' to '.$day], $this->read($moon, '2027-09-10', '2027-09-20', new DateTimeZone($zone)));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function clocks(): iterable
    {
        yield 'before midnight' => ['UTC', '2027-09-15'];
        yield 'after midnight' => ['Europe/Paris', '2027-09-16'];
    }

    public function testALongTitleIsCut(): void
    {
        $almanac = new Almanac([new Definition('long', str_repeat('é', 250), RuleParser::parse('07-01'))], Time::toronto());

        self::assertSame(str_repeat('é', 200), AlmanacHolidays::between($almanac, '2027-01-01', '2027-12-31', Time::toronto())[0]->name);
    }

    public function testDaysInTheWrongOrderAreRefused(): void
    {
        $this->expectException(InvalidDay::class);

        AlmanacHolidays::between(new Almanac([], Time::toronto()), '2027-12-31', '2027-01-01', Time::toronto());
    }

    public function testAYearARuleCannotComputeIsRefused(): void
    {
        $this->expectException(InvalidDay::class);

        $this->read(new Definition('easter', 'Easter', RuleParser::parse('easter')), '1500-01-01', '1500-12-31');
    }
}
