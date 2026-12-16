<?php

declare(strict_types=1);

namespace Phil\TimezoneDisplay\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use Phil\TimezoneDisplay\Attendance;
use Phil\TimezoneDisplay\DisplayedTime;
use Phil\TimezoneDisplay\EventTime;
use Phil\TimezoneDisplay\FormatStyle;
use Phil\TimezoneDisplay\FormattedTime;
use Phil\TimezoneDisplay\LocalTimeFormatter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(LocalTimeFormatter::class)]
#[CoversClass(DisplayedTime::class)]
#[CoversClass(FormattedTime::class)]
#[CoversClass(FormatStyle::class)]
#[UsesClass(EventTime::class)]
final class LocalTimeFormatterTest extends TestCase
{
    private const string CONTROLLER = 'data-phil--timezone-display--local-time';

    private DateTimeImmutable $instant;

    protected function setUp(): void
    {
        $this->instant = new DateTimeImmutable('2026-12-12T00:00:00Z');
    }

    public function testAnInPersonEventShowsTheVenueTimeThenTheVisitorsWhenItDiffers(): void
    {
        $event = new EventTime($this->instant, new DateTimeZone('America/Toronto'), Attendance::InPerson);

        $displayed = new LocalTimeFormatter()->formatEvent($event, new DateTimeZone('America/Regina'), 'fr_CA');

        self::assertSame('2026-12-12T00:00:00Z', $displayed->datetime);
        self::assertEquals(new FormattedTime('11 déc. 2026, 19 h 00', 'America/Toronto', 'HNE', 'Toronto'), $displayed->shown);
        self::assertEquals(new FormattedTime('11 déc. 2026, 18 h 00', 'America/Regina', 'HNC', 'Regina'), $displayed->visitor);
        self::assertSame([
            'datetime' => '2026-12-12T00:00:00Z',
            'data-controller' => 'phil--timezone-display--local-time',
            self::CONTROLLER.'-zone-value' => 'America/Toronto',
            self::CONTROLLER.'-attendance-value' => 'in-person',
            self::CONTROLLER.'-locale-value' => 'fr-CA',
            self::CONTROLLER.'-date-style-value' => 'medium',
            self::CONTROLLER.'-time-style-value' => 'short',
        ], $displayed->attributes);
    }

    public function testAVisitorOnTheVenuesOffsetSeesOneTime(): void
    {
        $event = new EventTime($this->instant, new DateTimeZone('America/Toronto'), Attendance::InPerson);

        $displayed = new LocalTimeFormatter()->formatEvent($event, new DateTimeZone('America/New_York'), 'en_CA');

        self::assertSame('America/Toronto', $displayed->shown->zone);
        self::assertNull($displayed->visitor);
    }

    public function testAnOnlineEventIsShownInTheVisitorsZoneAlone(): void
    {
        $event = new EventTime($this->instant, new DateTimeZone('America/Toronto'), Attendance::Online);

        $displayed = new LocalTimeFormatter()->formatEvent($event, new DateTimeZone('Europe/Paris'), 'fr_FR');

        self::assertEquals(new FormattedTime('12 déc. 2026, 01:00', 'Europe/Paris', 'UTC+1', 'Paris'), $displayed->shown);
        self::assertNull($displayed->visitor);
        self::assertSame('Europe/Paris', $displayed->attributes[self::CONTROLLER.'-zone-value']);
        self::assertSame('online', $displayed->attributes[self::CONTROLLER.'-attendance-value']);
    }

    public function testATimeOfNoVenueIsAnOnlineOneInTheVisitorsZone(): void
    {
        $displayed = new LocalTimeFormatter()->format($this->instant, new DateTimeZone('Etc/UTC'), 'en_US@calendar=gregorian');

        self::assertEquals(new FormattedTime("Dec 12, 2026, 12:00\u{202F}AM", 'Etc/UTC', 'UTC', null), $displayed->shown);
        self::assertNull($displayed->visitor);
        self::assertSame('online', $displayed->attributes[self::CONTROLLER.'-attendance-value']);
        self::assertSame('en-US', $displayed->attributes[self::CONTROLLER.'-locale-value']);
    }

    public function testAZoneWithoutACityHasNone(): void
    {
        $formatter = new LocalTimeFormatter();

        self::assertNull($formatter->format($this->instant, new DateTimeZone('UTC'), 'fr_CA')->shown->city);
        self::assertNull($formatter->format($this->instant, new DateTimeZone('+05:00'), 'fr_CA')->shown->city);
        self::assertSame('Calcutta', $formatter->format($this->instant, new DateTimeZone('Asia/Kolkata'), 'fr_CA')->shown->city);
    }

    public function testTheStylesAreThoseOfTheServerAndOfTheBrowser(): void
    {
        $displayed = new LocalTimeFormatter(FormatStyle::Full, FormatStyle::None)
            ->format($this->instant, new DateTimeZone('Asia/Kolkata'), 'en_CA');

        self::assertSame('Saturday, December 12, 2026', $displayed->shown->text);
        self::assertSame('GMT+5:30', $displayed->shown->abbreviation);
        self::assertSame('full', $displayed->attributes[self::CONTROLLER.'-date-style-value']);
        self::assertSame('none', $displayed->attributes[self::CONTROLLER.'-time-style-value']);

        $long = new LocalTimeFormatter(FormatStyle::Long, FormatStyle::Medium)
            ->format($this->instant, new DateTimeZone('Asia/Kolkata'), 'en_CA');
        self::assertSame("December 12, 2026 at 5:30:00\u{202F}a.m.", $long->shown->text);

        $short = new LocalTimeFormatter(FormatStyle::Short, FormatStyle::Full)
            ->format($this->instant, new DateTimeZone('Asia/Kolkata'), 'en_CA');
        self::assertSame("2026-12-12, 5:30:00\u{202F}a.m. India Standard Time", $short->shown->text);
    }
}
