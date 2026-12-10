<?php

declare(strict_types=1);

namespace Phil\SearchConsole\Tests\Unit;

use DateTimeImmutable;
use Phil\SearchConsole\Aggregation;
use Phil\SearchConsole\CrawlBlock;
use Phil\SearchConsole\DataState;
use Phil\SearchConsole\DateRange;
use Phil\SearchConsole\Dimension;
use Phil\SearchConsole\Exception\InvalidQuery;
use Phil\SearchConsole\Filter;
use Phil\SearchConsole\FilterOperator;
use Phil\SearchConsole\PermissionLevel;
use Phil\SearchConsole\Property;
use Phil\SearchConsole\Row;
use Phil\SearchConsole\SearchAnalyticsQuery;
use Phil\SearchConsole\SearchType;
use Phil\Url\Url;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Property::class)]
#[CoversClass(DateRange::class)]
#[CoversClass(Filter::class)]
#[CoversClass(SearchAnalyticsQuery::class)]
#[CoversClass(Row::class)]
#[CoversClass(Dimension::class)]
#[CoversClass(PermissionLevel::class)]
#[CoversClass(CrawlBlock::class)]
final class ValuesTest extends TestCase
{
    public function testADomainPropertyIsReadInLowercaseAscii(): void
    {
        $property = Property::of('sc-domain:Bücher.Example');

        self::assertSame('sc-domain:xn--bcher-kva.example', $property->siteUrl);
        self::assertSame('sc-domain:xn--bcher-kva.example', $property->toString());
        self::assertSame('sc-domain:xn--bcher-kva.example', (string) $property);
        self::assertSame('xn--bcher-kva.example', $property->host());
        self::assertTrue($property->isDomain());
        self::assertTrue($property->equals(Property::domain('xn--bcher-kva.example')));
        self::assertSame('sc-domain:example.com', Property::domain('example.com.')->siteUrl);
    }

    public function testAPrefixPropertyIsReadAsGoogleWritesIt(): void
    {
        $property = Property::of('HTTPS://Example.com/blog/');

        self::assertSame('https://example.com/blog/', $property->siteUrl);
        self::assertSame('example.com', $property->host());
        self::assertFalse($property->isDomain());
        self::assertSame('https://example.com/', Property::of('https://example.com')->siteUrl);
        self::assertFalse($property->equals(Property::of('https://example.com/')));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notProperties(): iterable
    {
        yield 'no scheme' => ['example.com'];
        yield 'an IP address' => ['https://192.0.2.1/'];
        yield 'a query' => ['https://example.com/?a=1'];
        yield 'a fragment' => ['https://example.com/#top'];
        yield 'a path without its slash' => ['https://example.com/blog'];
        yield 'an empty domain' => ['sc-domain:'];
        yield 'a domain with a path' => ['sc-domain:example.com/blog'];
        yield 'a domain with a port' => ['sc-domain:example.com:8443'];
        yield 'a domain with a scheme' => ['sc-domain:https://example.com'];
    }

    #[DataProvider('notProperties')]
    public function testWhatIsNoPropertyIsRefused(string $siteUrl): void
    {
        $this->expectException(InvalidQuery::class);

        Property::of($siteUrl);
    }

    public function testTheMessageOfARefusedPropertySaysWhatOneIs(): void
    {
        try {
            Property::of('nothing');
            self::fail('A property was read.');
        } catch (InvalidQuery $invalidQuery) {
            self::assertStringStartsWith('A property is "sc-domain:" and a domain, or an address prefix such as "https://example.com/": ', $invalidQuery->getMessage());
            self::assertNotNull($invalidQuery->getPrevious());
            self::assertSame(0, $invalidQuery->getCode());
        }

        try {
            Property::domain('a b');
            self::fail('A domain was read.');
        } catch (InvalidQuery $invalidQuery) {
            self::assertStringStartsWith('A domain property names a host, such as "sc-domain:example.com": ', $invalidQuery->getMessage());
            self::assertNotNull($invalidQuery->getPrevious());
            self::assertSame(0, $invalidQuery->getCode());
        }

        $this->expectExceptionMessageIsOrContains('An address prefix property has no query nor fragment, and its path ends with "/".');
        Property::of('https://example.com/a');
    }

    public function testADomainPropertyCoversEverySchemeAndSubdomain(): void
    {
        $property = Property::domain('example.com');

        self::assertTrue($property->covers(Url::fromString('http://example.com/a')));
        self::assertTrue($property->covers(Url::fromString('https://shop.example.com:8443/b?c')));
        self::assertFalse($property->covers(Url::fromString('https://example.org/')));
        self::assertFalse($property->covers(Url::fromString('https://notexample.com/')));
    }

    public function testAPrefixPropertyCoversTheAddressesUnderIt(): void
    {
        $property = Property::of('https://example.com/blog/');

        self::assertTrue($property->covers(Url::fromString('https://example.com/blog/')));
        self::assertTrue($property->covers(Url::fromString('https://example.com/blog/post?x=1')));
        self::assertFalse($property->covers(Url::fromString('https://example.com/blogger')));
        self::assertFalse($property->covers(Url::fromString('http://example.com/blog/post')));
        self::assertFalse($property->covers(Url::fromString('https://www.example.com/blog/post')));
        self::assertFalse($property->covers(Url::fromString('https://example.com:8443/blog/post')));
        self::assertFalse($property->covers(Url::fromString('https://example.org/blog/post')));
    }

    public function testARangeIsTwoDaysInOrder(): void
    {
        $range = DateRange::of('2026-11-01', '2026-11-30');

        self::assertSame('2026-11-01', $range->start);
        self::assertSame('2026-11-30', $range->end);
        self::assertTrue($range->includes('2026-11-01'));
        self::assertTrue($range->includes('2026-11-30'));
        self::assertFalse($range->includes('2026-10-31'));
        self::assertFalse($range->includes('2026-12-01'));

        $day = DateRange::day('2026-02-28');
        self::assertSame('2026-02-28', $day->start);
        self::assertSame('2026-02-28', $day->end);
        self::assertSame('2026-12-05', DateRange::of('2026-12-05', '2026-12-05')->end);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function badRanges(): iterable
    {
        yield 'reversed' => ['2026-11-02', '2026-11-01', 'A range starts on or before its end: 2026-11-02 comes after 2026-11-01.'];
        yield 'no day' => ['2026-02-30', '2026-03-01', 'A day is written YYYY-MM-DD, such as 2026-12-05: "2026-02-30" is not one.'];
        yield 'another format' => ['2026-11-01', '01/12/2026', 'A day is written YYYY-MM-DD, such as 2026-12-05: "01/12/2026" is not one.'];
        yield 'a time' => ['2026-11-01 10:00', '2026-11-02', 'A day is written YYYY-MM-DD, such as 2026-12-05: "2026-11-01 10:00" is not one.'];
        yield 'long text cut' => [str_repeat('é', 50), '2026-11-02', 'A day is written YYYY-MM-DD, such as 2026-12-05: "'.str_repeat('é', 40).'" is not one.'];
    }

    #[DataProvider('badRanges')]
    public function testABadRangeIsRefused(string $start, string $end, string $message): void
    {
        $this->expectException(InvalidQuery::class);
        $this->expectExceptionMessageIsOrContains($message);

        DateRange::of($start, $end);
    }

    public function testTheLastDaysEndTheDayBeforeInPacificTime(): void
    {
        // 03:00 in Montréal on the 5th is midnight in Los Angeles on the 5th: the last day is the 4th.
        $range = DateRange::lastDays(28, new DateTimeImmutable('2026-12-05T03:00:00-05:00'));
        self::assertSame('2026-11-07', $range->start);
        self::assertSame('2026-12-04', $range->end);

        // 02:59 in Montréal is still the 4th in Los Angeles: the last day is the 3rd.
        $range = DateRange::lastDays(1, new DateTimeImmutable('2026-12-05T02:59:00-05:00'));
        self::assertSame('2026-12-03', $range->start);
        self::assertSame('2026-12-03', $range->end);

        self::assertSame('2025-07-23', DateRange::lastDays(500, new DateTimeImmutable('2026-12-05T12:00:00Z'))->start);
    }

    public function testTheLastDaysCountFromOneToFiveHundred(): void
    {
        foreach ([0, 501] as $days) {
            try {
                DateRange::lastDays($days, new DateTimeImmutable());
                self::fail('A range was made.');
            } catch (InvalidQuery $refused) {
                self::assertSame(\sprintf('A range counts from 1 to 500 days, %d given.', $days), $refused->getMessage());
            }
        }
    }

    public function testAFilterIsWrittenAsTheApiReadsIt(): void
    {
        self::assertSame(['dimension' => 'query', 'operator' => 'equals', 'expression' => 'jeu'], Filter::equals(Dimension::Query, 'jeu')->toArray());
        self::assertSame(['dimension' => 'page', 'operator' => 'contains', 'expression' => '/blog/'], Filter::contains(Dimension::Page, '/blog/')->toArray());
        self::assertSame(['dimension' => 'country', 'operator' => 'includingRegex', 'expression' => '^(can|fra)$'], Filter::matches(Dimension::Country, '^(can|fra)$')->toArray());
        self::assertSame(FilterOperator::ExcludingRegex, new Filter(Dimension::Device, FilterOperator::ExcludingRegex, 'TABLET')->operator);
        self::assertSame(str_repeat('a', 4096), new Filter(Dimension::Query, FilterOperator::Equals, str_repeat('a', 4096))->expression);
    }

    /**
     * @return iterable<string, array{Dimension, string, string}>
     */
    public static function badFilters(): iterable
    {
        yield 'the date' => [Dimension::Date, 'a', 'The date dimension cannot be filtered: the range bounds it.'];
        yield 'the hour' => [Dimension::Hour, 'a', 'The hour dimension cannot be filtered: the range bounds it.'];
        yield 'empty' => [Dimension::Query, '', "A filter's expression is UTF-8 text of 1 to 4096 bytes."];
        yield 'too long' => [Dimension::Query, str_repeat('a', 4097), "A filter's expression is UTF-8 text of 1 to 4096 bytes."];
        yield 'no UTF-8' => [Dimension::Query, "\xFF", "A filter's expression is UTF-8 text of 1 to 4096 bytes."];
    }

    #[DataProvider('badFilters')]
    public function testABadFilterIsRefused(Dimension $dimension, string $expression, string $message): void
    {
        $this->expectException(InvalidQuery::class);
        $this->expectExceptionMessageIsOrContains($message);

        new Filter($dimension, FilterOperator::Equals, $expression);
    }

    public function testOnlyTheDateAndTheHourCannotBeFiltered(): void
    {
        $filterable = array_filter(Dimension::cases(), static fn (Dimension $dimension): bool => $dimension->isFilterable());

        self::assertSame([Dimension::Query, Dimension::Page, Dimension::Country, Dimension::Device, Dimension::SearchAppearance], array_values($filterable));
    }

    public function testAQueryIsWrittenAsTheApiReadsIt(): void
    {
        $query = new SearchAnalyticsQuery(DateRange::of('2026-11-01', '2026-11-30'));

        self::assertSame([
            'startDate' => '2026-11-01',
            'endDate' => '2026-11-30',
            'dimensions' => [],
            'type' => 'web',
            'aggregationType' => 'auto',
            'dataState' => 'final',
            'rowLimit' => 1000,
            'startRow' => 0,
        ], $query->toArray());

        $query = new SearchAnalyticsQuery(
            DateRange::of('2026-11-01', '2026-11-30'),
            [Dimension::Hour, Dimension::Query],
            SearchType::Image,
            [Filter::equals(Dimension::Country, 'can'), Filter::contains(Dimension::Page, '/fr/')],
            Aggregation::ByPage,
            DataState::HourlyAll,
            25_000,
            50_000,
        );

        self::assertSame([
            'startDate' => '2026-11-01',
            'endDate' => '2026-11-30',
            'dimensions' => ['hour', 'query'],
            'type' => 'image',
            'aggregationType' => 'byPage',
            'dataState' => 'hourly_all',
            'rowLimit' => 25_000,
            'startRow' => 50_000,
            'dimensionFilterGroups' => [['groupType' => 'and', 'filters' => [
                ['dimension' => 'country', 'operator' => 'equals', 'expression' => 'can'],
                ['dimension' => 'page', 'operator' => 'contains', 'expression' => '/fr/'],
            ]]],
        ], $query->toArray());

        $next = $query->startingAt(75_000);
        self::assertSame(75_000, $next->startRow);
        self::assertSame([...$query->toArray(), 'startRow' => 75_000], $next->toArray());
        self::assertSame(1, new SearchAnalyticsQuery(DateRange::day('2026-11-01'), rowLimit: 1)->rowLimit);
    }

    /**
     * @return iterable<string, array{callable(): SearchAnalyticsQuery, string}>
     */
    public static function badQueries(): iterable
    {
        $range = DateRange::day('2026-11-01');

        yield 'a dimension twice' => [static fn (): SearchAnalyticsQuery => new SearchAnalyticsQuery($range, [Dimension::Query, Dimension::Page, Dimension::Query]), 'A dimension groups the rows once.'];
        yield 'too many filters' => [static fn (): SearchAnalyticsQuery => new SearchAnalyticsQuery($range, filters: array_fill(0, 21, Filter::equals(Dimension::Query, 'a'))), 'A query holds 20 filters at most.'];
        yield 'the hour without its state' => [static fn (): SearchAnalyticsQuery => new SearchAnalyticsQuery($range, [Dimension::Hour], dataState: DataState::All), 'The hour dimension needs the hourly_all data state.'];
        yield 'no row' => [static fn (): SearchAnalyticsQuery => new SearchAnalyticsQuery($range, rowLimit: 0), 'A page holds 1 to 25000 rows, 0 asked.'];
        yield 'too many rows' => [static fn (): SearchAnalyticsQuery => new SearchAnalyticsQuery($range, rowLimit: 25_001), 'A page holds 1 to 25000 rows, 25001 asked.'];
        yield 'a row before the first' => [static fn (): SearchAnalyticsQuery => new SearchAnalyticsQuery($range, startRow: -1), 'The first row of a page is 0 or more, -1 given.'];
    }

    /**
     * @param callable(): SearchAnalyticsQuery $query
     */
    #[DataProvider('badQueries')]
    public function testABadQueryIsRefused(callable $query, string $message): void
    {
        $this->expectException(InvalidQuery::class);
        $this->expectExceptionMessageIsOrContains($message);

        $query();
    }

    public function testTwentyFiltersAreAccepted(): void
    {
        self::assertCount(20, new SearchAnalyticsQuery(DateRange::day('2026-11-01'), filters: array_fill(0, 20, Filter::equals(Dimension::Query, 'a')))->filters);
    }

    public function testARowGivesItsKeyByDimension(): void
    {
        $row = new Row(['query' => 'jeu', 'date' => '2026-11-01'], 3, 40, 0.075, 4.2);

        self::assertSame('jeu', $row->key(Dimension::Query));
        self::assertSame('2026-11-01', $row->key(Dimension::Date));
        self::assertNull($row->key(Dimension::Page));
        self::assertFalse($row->provisional);
    }

    public function testOnlyAnUnverifiedAccountCannotRead(): void
    {
        self::assertTrue(PermissionLevel::Owner->canRead());
        self::assertTrue(PermissionLevel::FullUser->canRead());
        self::assertTrue(PermissionLevel::RestrictedUser->canRead());
        self::assertFalse(PermissionLevel::Unverified->canRead());
    }

    public function testEachBlockSaysWhereToChangeIt(): void
    {
        self::assertSame("The site's robots.txt disallows the page: Google does not crawl it. Remove the Disallow rule that matches its path.", CrawlBlock::RobotsTxt->explain());
        self::assertSame('The page\'s <meta name="robots"> says noindex: Google crawls it and leaves it out. Remove noindex from the tag.', CrawlBlock::MetaTag->explain());
        self::assertSame("The page's X-Robots-Tag header says noindex: Google crawls it and leaves it out. Remove noindex from the header.", CrawlBlock::HttpHeader->explain());
    }
}
