<?php

declare(strict_types=1);

namespace Phil\SearchConsoleBundle\Tests\Unit\Domain;

use Closure;
use DateTimeImmutable;
use Phil\SearchConsole\Dimension;
use Phil\SearchConsole\Exception\InvalidQuery;
use Phil\SearchConsole\Row;
use Phil\SearchConsole\SearchType;
use Phil\SearchConsoleBundle\Domain\Exception\InvalidSettings;
use Phil\SearchConsoleBundle\Domain\Exception\SearchConsoleBundleException;
use Phil\SearchConsoleBundle\Domain\Exception\UnknownProperty;
use Phil\SearchConsoleBundle\Domain\Measure;
use Phil\SearchConsoleBundle\Domain\ValueObject\DayFigures;
use Phil\SearchConsoleBundle\Domain\ValueObject\PropertySettings;
use Phil\SearchConsoleBundle\Domain\ValueObject\Totals;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(DayFigures::class)]
#[CoversClass(Totals::class)]
#[CoversClass(Measure::class)]
#[CoversClass(PropertySettings::class)]
#[CoversClass(InvalidSettings::class)]
#[CoversClass(UnknownProperty::class)]
final class ValuesTest extends TestCase
{
    public function testTheFiguresOfADay(): void
    {
        $row = new Row(['date' => '2026-12-04'], 3, 30, 0.1, 2.5);

        self::assertEquals(new DayFigures('2026-12-04', 3, 30, 0.1, 2.5), DayFigures::of('2026-12-04', $row, false));
        self::assertTrue(DayFigures::of('2026-12-04', $row, true)->provisional);
        self::assertTrue(DayFigures::of('2026-12-04', new Row([], 0, 1, 0.0, 1.0, true), false)->provisional);
        self::assertEquals(new DayFigures('2026-12-04', 0, 0, 0.0, 0.0, true), DayFigures::empty('2026-12-04', true));
        self::assertFalse(DayFigures::empty('2026-12-04', false)->provisional);
    }

    public function testADayIsOne(): void
    {
        try {
            new DayFigures('2026-02-30', 0, 0, 0.0, 0.0);
            self::fail('The day was taken.');
        } catch (InvalidSettings $invalidSettings) {
            self::assertInstanceOf(SearchConsoleBundleException::class, $invalidSettings);
            self::assertInstanceOf(InvalidQuery::class, $invalidSettings->getPrevious());
            self::assertStringContainsString('"2026-02-30" is not one', $invalidSettings->getMessage());
        }
    }

    #[TestWith([-1, 0])]
    #[TestWith([0, -1])]
    public function testCountsStartAtZero(int $clicks, int $impressions): void
    {
        $this->expectExceptionObject(new InvalidSettings('Clicks and impressions are counted from zero.'));

        new DayFigures('2026-12-04', $clicks, $impressions, 0.0, 0.0);
    }

    public function testTotalsWeighThePositionByTheImpressions(): void
    {
        $totals = Totals::of([new DayFigures('2026-12-03', 1, 10, 0.1, 2.0), new DayFigures('2026-12-04', 3, 30, 0.1, 6.0), new DayFigures('2026-12-05', 0, 0, 0.0, 0.0)]);

        self::assertSame([4, 40, 0.1, 5.0, 3], [$totals->clicks, $totals->impressions, $totals->ctr, $totals->position, $totals->days]);
        self::assertSame(4.0, Measure::Clicks->of($totals));
        self::assertSame(40.0, Measure::Impressions->of($totals));
        self::assertSame(0.1, Measure::Ctr->of($totals));
        self::assertSame(5.0, Measure::Position->of($totals));
    }

    public function testTotalsWithoutImpressions(): void
    {
        $totals = Totals::of([new DayFigures('2026-12-04', 0, 0, 0.0, 0.0)]);

        self::assertSame([0, 0, 0.0, 0.0, 1], [$totals->clicks, $totals->impressions, $totals->ctr, $totals->position, $totals->days]);
        self::assertSame(0, Totals::of([])->days);
    }

    public function testTheTitlesOfTheMeasures(): void
    {
        self::assertSame(['Clicks', 'Impressions', 'Click rate', 'Average position'], array_map(static fn (Measure $measure): string => $measure->title(), Measure::cases()));
    }

    public function testTheSettingsOfAProperty(): void
    {
        $settings = PropertySettings::of('site_2', 'https://example.com/', ['image', 'web'], ['country'], 480, 1_000_000);

        self::assertSame('site_2', $settings->name);
        self::assertSame('https://example.com/', $settings->property->siteUrl);
        self::assertSame([SearchType::Image, SearchType::Web], $settings->types);
        self::assertSame([Dimension::Country], $settings->dimensions);
        self::assertSame([480, 1_000_000], [$settings->initialDays, $settings->maxRows]);
        self::assertSame(SearchType::Web, $settings->mainType());
        self::assertSame(SearchType::News, PropertySettings::of('site', 'sc-domain:example.com', ['news', 'image'], [], 1, 1)->mainType());
        self::assertSame(['2026-12-02', '2026-12-04'], [PropertySettings::of('site', 'sc-domain:example.com', ['web'], [], 3, 1)->initialRange(new DateTimeImmutable('2026-12-05 12:00 UTC'))->start, PropertySettings::of('site', 'sc-domain:example.com', ['web'], [], 3, 1)->initialRange(new DateTimeImmutable('2026-12-05 12:00 UTC'))->end]);
    }

    public function testTheDefaultSettings(): void
    {
        $settings = new PropertySettings('site', PropertySettings::of('site', 'sc-domain:example.com', ['web'], [], 1, 1)->property);

        self::assertSame([[SearchType::Web], [Dimension::Query, Dimension::Page], 30, 50_000], [$settings->types, $settings->dimensions, $settings->initialDays, $settings->maxRows]);
    }

    /**
     * @param list<string> $types
     * @param list<string> $dimensions
     */
    #[TestWith(['Site', 'sc-domain:example.com', ['web'], [], 1, 1, 'A property name is 1 to 64 lowercase letters, digits or underscores, starting with a letter: "Site" is not one.'])]
    #[TestWith(['1site', 'sc-domain:example.com', ['web'], [], 1, 1, 'A property name'])]
    #[TestWith(['site', 'example.com', ['web'], [], 1, 1, 'A property is'])]
    #[TestWith(['site', 'sc-domain:example.com', [], [], 1, 1, 'A property is copied for one type of search or more, each once.'])]
    #[TestWith(['site', 'sc-domain:example.com', ['web', 'web'], [], 1, 1, 'A property is copied for one type of search or more, each once.'])]
    #[TestWith(['site', 'sc-domain:example.com', ['shopping'], [], 1, 1, '"shopping" is not a type of search.'])]
    #[TestWith(['site', 'sc-domain:example.com', ['web'], ['colour'], 1, 1, '"colour" is not a dimension.'])]
    #[TestWith(['site', 'sc-domain:example.com', ['web'], ['query', 'query'], 1, 1, 'A dimension of the detailed rows comes once.'])]
    #[TestWith(['site', 'sc-domain:example.com', ['web'], ['date'], 1, 1, 'The detailed rows are grouped by day already, and never by hour.'])]
    #[TestWith(['site', 'sc-domain:example.com', ['web'], ['hour'], 1, 1, 'The detailed rows are grouped by day already, and never by hour.'])]
    #[TestWith(['site', 'sc-domain:example.com', ['web'], [], 0, 1, 'The first copy reads 1 to 480 days back, 0 asked.'])]
    #[TestWith(['site', 'sc-domain:example.com', ['web'], [], 481, 1, 'The first copy reads 1 to 480 days back, 481 asked.'])]
    #[TestWith(['site', 'sc-domain:example.com', ['web'], [], 1, 0, 'A copy keeps 1 to 1000000 detailed rows, 0 asked.'])]
    #[TestWith(['site', 'sc-domain:example.com', ['web'], [], 1, 1_000_001, 'A copy keeps 1 to 1000000 detailed rows, 1000001 asked.'])]
    public function testSettingsOutOfBounds(string $name, string $siteUrl, array $types, array $dimensions, int $initialDays, int $maxRows, string $message): void
    {
        $this->expectException(InvalidSettings::class);
        $this->expectExceptionMessageIsOrContains($message);

        PropertySettings::of($name, $siteUrl, $types, $dimensions, $initialDays, $maxRows);
    }

    public function testALongNameIsCutInTheMessage(): void
    {
        try {
            PropertySettings::of(str_repeat('x', 65), 'sc-domain:example.com', ['web'], [], 1, 1);
            self::fail('The name was taken.');
        } catch (InvalidSettings $invalidSettings) {
            self::assertStringContainsString('"'.str_repeat('x', 64).'" is not one', $invalidSettings->getMessage());
        }

        self::assertSame('site'.str_repeat('x', 60), PropertySettings::of('site'.str_repeat('x', 60), 'sc-domain:example.com', ['web'], [], 1, 1)->name);
        self::assertStringContainsString('"'.str_repeat('y', 40).'" is not a type', $this->failure(static fn (): PropertySettings => PropertySettings::of('site', 'sc-domain:example.com', [str_repeat('y', 41)], [], 1, 1)));
        self::assertStringContainsString('"'.str_repeat('z', 40).'" is not a dimension', $this->failure(static fn (): PropertySettings => PropertySettings::of('site', 'sc-domain:example.com', ['web'], [str_repeat('z', 41)], 1, 1)));
        self::assertSame('No Search Console property is configured under the name "a'.str_repeat('é', 63).'".', UnknownProperty::named('a'.str_repeat('é', 64))->getMessage());
        self::assertStringContainsString('"'.str_repeat('é', 64).'" is not one', $this->failure(static fn (): PropertySettings => PropertySettings::of(str_repeat('é', 65), 'sc-domain:example.com', ['web'], [], 1, 1)));
        self::assertStringContainsString('"'.str_repeat('é', 40).'" is not a type', $this->failure(static fn (): PropertySettings => PropertySettings::of('site', 'sc-domain:example.com', [str_repeat('é', 41)], [], 1, 1)));
        self::assertStringContainsString('"'.str_repeat('é', 40).'" is not a dimension', $this->failure(static fn (): PropertySettings => PropertySettings::of('site', 'sc-domain:example.com', ['web'], [str_repeat('é', 41)], 1, 1)));
    }

    private function failure(Closure $settings): string
    {
        try {
            $settings();
        } catch (InvalidSettings $invalidSettings) {
            return $invalidSettings->getMessage();
        }

        self::fail('The settings were taken.');
    }
}
