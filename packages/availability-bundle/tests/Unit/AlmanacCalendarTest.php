<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Tests\Unit;

use Phil\Almanac\ChineseNewYear;
use Phil\Almanac\Definition;
use Phil\Almanac\Rule\ChineseNewYearRule;
use Phil\Almanac\Rule\FixedDate;
use Phil\AlmanacBundle\Application\AlmanacFactory;
use Phil\AlmanacBundle\Application\Definitions;
use Phil\Availability\Holidays\Holiday;
use Phil\AvailabilityBundle\Integration\Almanac\AlmanacCalendar;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AlmanacCalendar::class)]
final class AlmanacCalendarTest extends TestCase
{
    public function testTheDatesOfItsTagsAndNoneForAYearNoRuleComputes(): void
    {
        $definitions = new Definitions([
            new Definition('christmas', 'Noël', new FixedDate(12, 25), days: 2, tags: ['closed']),
            new Definition('new-year', 'Nouvel An lunaire', new ChineseNewYearRule(), tags: ['closed']),
            new Definition('eve', 'Réveillon', new FixedDate(12, 24), tags: ['party']),
        ]);
        $calendar = new AlmanacCalendar(new AlmanacFactory($definitions, 'America/Toronto'), ['closed']);

        self::assertEquals([new Holiday('christmas', 'Noël', '2027-12-25', 2)], $calendar->between('2027-12-01', '2027-12-31'));
        self::assertSame([], $calendar->between('2027-12-27', '2027-12-31'));
        self::assertSame([], $calendar->between((ChineseNewYear::LAST_YEAR + 5).'-12-01', (ChineseNewYear::LAST_YEAR + 5).'-12-31'));
    }
}
