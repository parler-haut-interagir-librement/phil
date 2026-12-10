<?php

declare(strict_types=1);

namespace Phil\SearchConsole\Tests\Unit;

use DateTimeImmutable;
use LogicException;
use Phil\SafeHttp\Exception\FetchFailed;
use Phil\SafeHttp\Limits;
use Phil\SafeHttp\SafeHttpClient;
use Phil\SearchConsole\Answer;
use Phil\SearchConsole\Auth\StaticAccessToken;
use Phil\SearchConsole\CrawlBlock;
use Phil\SearchConsole\DataState;
use Phil\SearchConsole\DateRange;
use Phil\SearchConsole\Dimension;
use Phil\SearchConsole\Exception\InvalidQuery;
use Phil\SearchConsole\Exception\RequestFailed;
use Phil\SearchConsole\Exception\Unreachable;
use Phil\SearchConsole\Exception\UnreadableAnswer;
use Phil\SearchConsole\PermissionLevel;
use Phil\SearchConsole\Property;
use Phil\SearchConsole\Row;
use Phil\SearchConsole\SearchAnalyticsQuery;
use Phil\SearchConsole\SearchAnalyticsReport;
use Phil\SearchConsole\SearchConsoleClient;
use Phil\SearchConsole\Site;
use Phil\SearchConsole\Sitemap;
use Phil\SearchConsole\SitemapContent;
use Phil\SearchConsole\UrlInspection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

#[CoversClass(SearchConsoleClient::class)]
#[CoversClass(SearchAnalyticsReport::class)]
#[CoversClass(Site::class)]
#[CoversClass(Sitemap::class)]
#[CoversClass(SitemapContent::class)]
#[CoversClass(UrlInspection::class)]
#[CoversClass(RequestFailed::class)]
#[CoversClass(Unreachable::class)]
#[CoversClass(UnreadableAnswer::class)]
final class SearchConsoleClientTest extends TestCase
{
    /** Public addresses of the documentation range, pinned so that no test resolves a name. */
    private const array RESOLVE = [
        'www.googleapis.com' => '93.184.215.20',
        'searchconsole.googleapis.com' => '93.184.215.21',
    ];

    /** @var list<array{method: string, url: string, options: array<array-key, mixed>}> */
    private array $requests = [];

    public function testTheLimitsHoldAPageOfRowsAndFollowNoRedirect(): void
    {
        $limits = SearchConsoleClient::limits();

        self::assertSame(30.0, $limits->timeout);
        self::assertSame(60.0, $limits->maxDuration);
        self::assertSame(16_777_216, $limits->maxBytes);
        self::assertSame(0, $limits->maxRedirects);
        self::assertSame('PhilSearchConsole/0.1', $limits->userAgent);
    }

    public function testThePropertiesOfTheAccountAreListed(): void
    {
        $client = $this->client(new MockResponse((string) json_encode(['siteEntry' => [
            ['siteUrl' => 'sc-domain:example.com', 'permissionLevel' => 'siteOwner'],
            ['siteUrl' => 'http://192.0.2.1/', 'permissionLevel' => 'siteOwner'],
            ['siteUrl' => 'https://example.org/blog/', 'permissionLevel' => 'siteRestrictedUser'],
            ['siteUrl' => 'https://example.net/', 'permissionLevel' => 'siteSomethingNew'],
        ]]), ['response_headers' => ['content-type' => 'application/json; charset=UTF-8']]));

        $sites = $client->sites();

        self::assertCount(3, $sites);
        self::assertSame('sc-domain:example.com', $sites[0]->property->siteUrl);
        self::assertSame(PermissionLevel::Owner, $sites[0]->permissionLevel);
        self::assertSame('https://example.org/blog/', $sites[1]->property->siteUrl);
        self::assertSame(PermissionLevel::RestrictedUser, $sites[1]->permissionLevel);
        self::assertSame(PermissionLevel::Unverified, $sites[2]->permissionLevel);

        self::assertSame('GET', $this->requests[0]['method']);
        self::assertSame('https://www.googleapis.com/webmasters/v3/sites', $this->requests[0]['url']);
        self::assertContains('Authorization: Bearer ya29.token', $this->headers(0));
        self::assertContains('Accept: application/json', $this->headers(0));
        self::assertNotContains('Content-Type: application/json', $this->headers(0));
        self::assertSame('', $this->requests[0]['options']['body']);
    }

    public function testNoPropertyIsAnEmptyList(): void
    {
        self::assertSame([], $this->client($this->json([]))->sites());
    }

    public function testAReportReadsItsRowsByDimension(): void
    {
        $client = $this->client($this->json([
            'rows' => [
                ['keys' => ['jeu de rôle', '2026-11-01'], 'clicks' => 12, 'impressions' => 340, 'ctr' => 0.0352, 'position' => 4.5],
                ['keys' => ['dés', '2026-11-02'], 'clicks' => 0, 'impressions' => '9007199254740993', 'ctr' => 0, 'position' => 12],
            ],
            'responseAggregationType' => 'byProperty',
        ]));
        $query = new SearchAnalyticsQuery(DateRange::of('2026-11-01', '2026-11-30'), [Dimension::Query, Dimension::Date], rowLimit: 2);

        $report = $client->searchAnalytics(Property::of('https://example.com/fr/'), $query);

        self::assertSame('POST', $this->requests[0]['method']);
        self::assertSame('https://www.googleapis.com/webmasters/v3/sites/https%3A%2F%2Fexample.com%2Ffr%2F/searchAnalytics/query', $this->requests[0]['url']);
        self::assertContains('Content-Type: application/json', $this->headers(0));
        self::assertSame('{"startDate":"2026-11-01","endDate":"2026-11-30","dimensions":["query","date"],"type":"web","aggregationType":"auto","dataState":"final","rowLimit":2,"startRow":0}', $this->requests[0]['options']['body']);

        self::assertSame($query, $report->query);
        self::assertSame('byProperty', $report->aggregation);
        self::assertTrue($report->isFinal());
        self::assertTrue($report->hasMore());
        self::assertEquals([
            new Row(['query' => 'jeu de rôle', 'date' => '2026-11-01'], 12, 340, 0.0352, 4.5),
            new Row(['query' => 'dés', 'date' => '2026-11-02'], 0, 9_007_199_254_740_993, 0.0, 12.0),
        ], $report->rows);
    }

    public function testADomainPropertyIsWrittenInThePath(): void
    {
        $client = $this->client($this->json(['rows' => [['keys' => [], 'clicks' => 5, 'impressions' => 9, 'ctr' => 0.5, 'position' => 1.25]]]));

        $report = $client->searchAnalytics(Property::domain('example.com'), new SearchAnalyticsQuery(DateRange::day('2026-11-01'), rowLimit: 2));

        self::assertSame('https://www.googleapis.com/webmasters/v3/sites/sc-domain%3Aexample.com/searchAnalytics/query', $this->requests[0]['url']);
        self::assertFalse($report->hasMore());
        self::assertNull($report->aggregation);
        self::assertSame([], $report->rows[0]->keys);
    }

    public function testTheLatestDaysAreMarkedProvisional(): void
    {
        $client = $this->client($this->json([
            'rows' => [
                ['keys' => ['2026-12-01'], 'clicks' => 1, 'impressions' => 2, 'ctr' => 0.5, 'position' => 1],
                ['keys' => ['2026-12-02'], 'clicks' => 1, 'impressions' => 2, 'ctr' => 0.5, 'position' => 1],
                ['keys' => ['2026-12-03'], 'clicks' => 1, 'impressions' => 2, 'ctr' => 0.5, 'position' => 1],
            ],
            'metadata' => ['firstIncompleteDate' => '2026-12-02'],
        ]));

        $report = $client->searchAnalytics(Property::domain('example.com'), new SearchAnalyticsQuery(DateRange::of('2026-12-01', '2026-12-03'), [Dimension::Date], dataState: DataState::All));

        self::assertSame('2026-12-02', $report->firstIncompleteDate);
        self::assertNull($report->firstIncompleteHour);
        self::assertFalse($report->isFinal());
        self::assertSame([false, true, true], array_map(static fn (Row $row): bool => $row->provisional, $report->rows));
    }

    public function testTheFirstIncompleteDayComesBeforeTheFirstIncompleteHour(): void
    {
        $answer = Answer::decode('test', (string) json_encode([
            'rows' => [['keys' => ['2026-12-03'], 'clicks' => 1, 'impressions' => 2, 'ctr' => 0.5, 'position' => 1]],
            'metadata' => ['firstIncompleteDate' => '2026-12-02', 'firstIncompleteHour' => '2026-12-04T13:00:00-08:00'],
        ]));

        $report = SearchAnalyticsReport::read($answer, new SearchAnalyticsQuery(DateRange::of('2026-12-01', '2026-12-04'), [Dimension::Date], dataState: DataState::All));

        self::assertTrue($report->rows[0]->provisional);
    }

    /**
     * @return iterable<string, array{string, string, ?string, ?string, string}>
     */
    public static function codesOfGoogle(): iterable
    {
        yield 'kept' => ['PERMISSION_DENIED', 'forbidden', 'PERMISSION_DENIED', 'forbidden', 'Google answered test with status 403 (PERMISSION_DENIED).'];
        yield 'text before' => ['x PERMISSION_DENIED', '<b>forbidden', null, null, 'Google answered test with status 403.'];
        yield 'text after' => ['PERMISSION_DENIED x', 'forbidden<b>', null, null, 'Google answered test with status 403.'];
        yield 'a line after' => ["PERMISSION_DENIED\n", "forbidden\n", null, null, 'Google answered test with status 403.'];
    }

    #[DataProvider('codesOfGoogle')]
    public function testOnlyCodesOfGooglesShapeAreKept(string $status, string $reason, ?string $keptStatus, ?string $keptReason, string $message): void
    {
        $failed = RequestFailed::answered('test', 403, $status, $reason, null, null);

        self::assertSame($message, $failed->getMessage());
        self::assertSame($keptStatus, $failed->googleStatus);
        self::assertSame($keptReason, $failed->reason);
    }

    public function testARowWithoutADayIsProvisionalWhenItsRangeReachesTheFirstIncompleteDay(): void
    {
        $answer = Answer::decode('test', (string) json_encode([
            'rows' => [['keys' => ['jeu'], 'clicks' => 1, 'impressions' => 2, 'ctr' => 0.5, 'position' => 1]],
            'metadata' => ['firstIncompleteDate' => '2026-12-02'],
        ]));

        $reaching = SearchAnalyticsReport::read($answer, new SearchAnalyticsQuery(DateRange::of('2026-11-01', '2026-12-02'), [Dimension::Query], dataState: DataState::All));
        $before = SearchAnalyticsReport::read($answer, new SearchAnalyticsQuery(DateRange::of('2026-11-01', '2026-12-01'), [Dimension::Query], dataState: DataState::All));

        self::assertTrue($reaching->rows[0]->provisional);
        self::assertFalse($before->rows[0]->provisional);
    }

    public function testTheLatestHoursAreMarkedProvisional(): void
    {
        $answer = Answer::decode('test', (string) json_encode([
            'rows' => [
                ['keys' => ['2026-12-04T12:00:00-08:00'], 'clicks' => 1, 'impressions' => 2, 'ctr' => 0.5, 'position' => 1],
                ['keys' => ['2026-12-04T13:00:00-08:00'], 'clicks' => 1, 'impressions' => 2, 'ctr' => 0.5, 'position' => 1],
                ['keys' => ['2026-12-04T20:59:59Z'], 'clicks' => 1, 'impressions' => 2, 'ctr' => 0.5, 'position' => 1],
                ['keys' => ['not an hour'], 'clicks' => 1, 'impressions' => 2, 'ctr' => 0.5, 'position' => 1],
            ],
            'metadata' => ['firstIncompleteHour' => '2026-12-04T13:00:00-08:00'],
        ]));

        $report = SearchAnalyticsReport::read($answer, new SearchAnalyticsQuery(DateRange::of('2026-12-03', '2026-12-04'), [Dimension::Hour], dataState: DataState::HourlyAll));

        self::assertNull($report->firstIncompleteDate);
        self::assertEquals(new DateTimeImmutable('2026-12-04T21:00:00Z'), $report->firstIncompleteHour);
        self::assertFalse($report->isFinal());
        self::assertSame([false, true, false, true], array_map(static fn (Row $row): bool => $row->provisional, $report->rows));
    }

    public function testAnHourIsComparedByItsDayWhenGoogleGivesOnlyTheFirstIncompleteDay(): void
    {
        $answer = Answer::decode('test', (string) json_encode([
            'rows' => [
                ['keys' => ['2026-12-03T23:00:00-08:00'], 'clicks' => 1, 'impressions' => 2, 'ctr' => 0.5, 'position' => 1],
                ['keys' => ['2026-12-04T00:00:00-08:00'], 'clicks' => 1, 'impressions' => 2, 'ctr' => 0.5, 'position' => 1],
                // An hour Google would write as its day alone counts as that day.
                ['keys' => ['2026-12-04'], 'clicks' => 1, 'impressions' => 2, 'ctr' => 0.5, 'position' => 1],
            ],
            'metadata' => ['firstIncompleteDate' => '2026-12-04'],
        ]));

        $report = SearchAnalyticsReport::read($answer, new SearchAnalyticsQuery(DateRange::of('2026-12-01', '2026-12-10'), [Dimension::Hour], dataState: DataState::HourlyAll));

        self::assertSame([false, true, true], array_map(static fn (Row $row): bool => $row->provisional, $report->rows));
    }

    public function testADayRowIsComparedWithTheDayOfTheFirstIncompleteHourInPacificTime(): void
    {
        $answer = Answer::decode('test', (string) json_encode([
            'rows' => [
                ['keys' => ['2026-12-03'], 'clicks' => 1, 'impressions' => 2, 'ctr' => 0.5, 'position' => 1],
                ['keys' => ['2026-12-04'], 'clicks' => 1, 'impressions' => 2, 'ctr' => 0.5, 'position' => 1],
            ],
            // 05:00 UTC on the 5th is 21:00 on the 4th in Los Angeles.
            'metadata' => ['firstIncompleteHour' => '2026-12-05T05:00:00Z'],
        ]));

        $report = SearchAnalyticsReport::read($answer, new SearchAnalyticsQuery(DateRange::of('2026-12-01', '2026-12-04'), [Dimension::Date], dataState: DataState::All));

        self::assertSame([false, true], array_map(static fn (Row $row): bool => $row->provisional, $report->rows));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function unreadableReports(): iterable
    {
        yield 'keys short of the dimensions' => [['rows' => [['keys' => ['a'], 'clicks' => 1, 'impressions' => 1, 'ctr' => 1, 'position' => 1]]], 'a row has 1 keys for 2 dimensions'];
        yield 'a count that is not one' => [['rows' => [['keys' => ['a', 'b'], 'clicks' => -1, 'impressions' => 1, 'ctr' => 1, 'position' => 1]]], '"clicks" is not a count'];
        yield 'a rate that is no number' => [['rows' => [['keys' => ['a', 'b'], 'clicks' => 1, 'impressions' => 1, 'ctr' => '1', 'position' => 1]]], '"ctr" is not a number'];
        yield 'a first incomplete day that is none' => [['metadata' => ['firstIncompleteDate' => 'yesterday']], 'The answer to searchAnalytics.query cannot be read: "firstIncompleteDate" is not a day.'];
        yield 'rows that are no list' => [['rows' => ['a' => 1]], '"rows" is not a list'];
    }

    /**
     * @param array<string, mixed> $answer
     */
    #[DataProvider('unreadableReports')]
    public function testAnUnreadableReportIsRefused(array $answer, string $message): void
    {
        $client = $this->client($this->json($answer));

        $this->expectExceptionMessageIsOrContains($message);

        $client->searchAnalytics(Property::domain('example.com'), new SearchAnalyticsQuery(DateRange::day('2026-11-01'), [Dimension::Query, Dimension::Page]));
    }

    public function testEveryRowIsReadPageAfterPage(): void
    {
        $client = $this->client(
            $this->json(['rows' => [$this->row('a'), $this->row('b')]]),
            $this->json(['rows' => [$this->row('c'), $this->row('d')]]),
            $this->json(['rows' => [$this->row('e')]]),
        );

        $rows = iterator_to_array($client->rows(Property::domain('example.com'), new SearchAnalyticsQuery(DateRange::day('2026-11-01'), [Dimension::Query], rowLimit: 2, startRow: 10)));

        self::assertSame(['a', 'b', 'c', 'd', 'e'], array_map(static fn (Row $row): ?string => $row->key(Dimension::Query), $rows));
        self::assertSame([0, 1, 2, 3, 4], array_keys($rows));
        self::assertSame(3, $this->sent());
        self::assertStringContainsString('"startRow":10}', $this->body(0));
        self::assertStringContainsString('"startRow":12}', $this->body(1));
        self::assertStringContainsString('"startRow":14}', $this->body(2));
    }

    public function testAFullLastPageAsksForOneMoreThatIsEmpty(): void
    {
        $client = $this->client($this->json(['rows' => [$this->row('a'), $this->row('b')]]), $this->json([]));

        $rows = iterator_to_array($client->rows(Property::domain('example.com'), new SearchAnalyticsQuery(DateRange::day('2026-11-01'), [Dimension::Query], rowLimit: 2)));

        self::assertCount(2, $rows);
        self::assertSame(2, $this->sent());
    }

    public function testTheRowsStopAtTheirMaximum(): void
    {
        $client = $this->client($this->json(['rows' => [$this->row('a'), $this->row('b')]]), $this->json(['rows' => [$this->row('c'), $this->row('d')]]));

        $rows = iterator_to_array($client->rows(Property::domain('example.com'), new SearchAnalyticsQuery(DateRange::day('2026-11-01'), [Dimension::Query], rowLimit: 2), 3));

        self::assertSame(['a', 'b', 'c'], array_map(static fn (Row $row): ?string => $row->key(Dimension::Query), $rows));
        self::assertSame(2, $this->sent());

        $one = iterator_to_array($this->client($this->json(['rows' => [$this->row('a'), $this->row('b')]]))->rows(Property::domain('example.com'), new SearchAnalyticsQuery(DateRange::day('2026-11-01'), [Dimension::Query], rowLimit: 2), 1));
        self::assertCount(1, $one);
    }

    public function testTheRowsReadOneAtLeast(): void
    {
        $client = $this->client();

        $this->expectException(InvalidQuery::class);
        $this->expectExceptionMessageIsOrContains('A read holds 1 row or more, 0 asked.');

        $client->rows(Property::domain('example.com'), new SearchAnalyticsQuery(DateRange::day('2026-11-01')), 0)->current();
    }

    public function testTheSitemapsOfAPropertyAreListed(): void
    {
        $client = $this->client($this->json(['sitemap' => [
            [
                'path' => 'https://example.com/sitemap.xml',
                'lastSubmitted' => '2026-11-01T10:00:00.123Z',
                'isPending' => false,
                'isSitemapsIndex' => true,
                'type' => 'sitemap',
                'lastDownloaded' => '2026-12-01T08:30:00-05:00',
                'warnings' => '2',
                'errors' => '0',
                'contents' => [['type' => 'web', 'submitted' => '120', 'indexed' => '0'], ['type' => 'image', 'submitted' => 4]],
            ],
            ['path' => 'https://example.com/news.xml', 'isPending' => true],
        ]]));

        $sitemaps = $client->sitemaps(Property::domain('example.com'));

        self::assertSame('https://www.googleapis.com/webmasters/v3/sites/sc-domain%3Aexample.com/sitemaps', $this->requests[0]['url']);
        self::assertEquals(new Sitemap(
            'https://example.com/sitemap.xml',
            'sitemap',
            new DateTimeImmutable('2026-11-01T10:00:00.123Z'),
            new DateTimeImmutable('2026-12-01T13:30:00Z'),
            false,
            true,
            2,
            0,
            [new SitemapContent('web', 120, 0), new SitemapContent('image', 4)],
        ), $sitemaps[0]);
        self::assertFalse($sitemaps[0]->isHealthy());
        self::assertEquals(new Sitemap('https://example.com/news.xml', pending: true), $sitemaps[1]);
        self::assertTrue($sitemaps[1]->isHealthy());
        self::assertFalse(new Sitemap('a', errors: 1)->isHealthy());
        self::assertFalse(new Sitemap('a')->pending);
        self::assertFalse(new Sitemap('a')->index);
    }

    public function testTheSitemapsOfAnIndexAreListed(): void
    {
        $client = $this->client($this->json([]));

        self::assertSame([], $client->sitemaps(Property::of('https://example.com/'), 'https://example.com/sitemap-index.xml'));
        self::assertSame('https://www.googleapis.com/webmasters/v3/sites/https%3A%2F%2Fexample.com%2F/sitemaps?sitemapIndex=https%3A%2F%2Fexample.com%2Fsitemap-index.xml', $this->requests[0]['url']);
    }

    public function testAnIndexOfAnotherSiteIsRefused(): void
    {
        $client = $this->client();

        $this->expectException(InvalidQuery::class);
        $this->expectExceptionMessageIsOrContains('The address is not one of the property https://example.com/.');

        $client->sitemaps(Property::of('https://example.com/'), 'https://example.org/sitemap.xml');
    }

    public function testAnAddressIsInspected(): void
    {
        $client = $this->client($this->json(['inspectionResult' => [
            'inspectionResultLink' => 'https://search.google.com/search-console/inspect?resource_id=sc-domain:example.com&id=abc',
            'indexStatusResult' => [
                'sitemap' => ['https://example.com/sitemap.xml'],
                'referringUrls' => ['https://example.com/', 'https://example.com/blog/'],
                'verdict' => 'NEUTRAL',
                'coverageState' => 'Excluded by ‘noindex’ tag',
                'robotsTxtState' => 'ALLOWED',
                'indexingState' => 'BLOCKED_BY_META_TAG',
                'lastCrawlTime' => '2026-11-30T04:12:09Z',
                'pageFetchState' => 'SUCCESSFUL',
                'googleCanonical' => 'https://example.com/a',
                'userCanonical' => 'https://example.com/a',
                'crawledAs' => 'MOBILE',
            ],
            'mobileUsabilityResult' => ['verdict' => 'PASS'],
        ]]));

        $inspection = $client->inspect(Property::domain('example.com'), 'https://www.example.com/a?b=1', 'fr-CA');

        self::assertSame('POST', $this->requests[0]['method']);
        self::assertSame('https://searchconsole.googleapis.com/v1/urlInspection/index:inspect', $this->requests[0]['url']);
        self::assertSame('{"inspectionUrl":"https://www.example.com/a?b=1","siteUrl":"sc-domain:example.com","languageCode":"fr-CA"}', $this->requests[0]['options']['body']);
        self::assertEquals(new UrlInspection(
            'https://www.example.com/a?b=1',
            'NEUTRAL',
            'Excluded by ‘noindex’ tag',
            'ALLOWED',
            'BLOCKED_BY_META_TAG',
            'SUCCESSFUL',
            new DateTimeImmutable('2026-11-30T04:12:09Z'),
            'MOBILE',
            'https://example.com/a',
            'https://example.com/a',
            ['https://example.com/sitemap.xml'],
            ['https://example.com/', 'https://example.com/blog/'],
            'https://search.google.com/search-console/inspect?resource_id=sc-domain:example.com&id=abc',
        ), $inspection);
        self::assertFalse($inspection->isIndexed());
        self::assertSame(CrawlBlock::MetaTag, $inspection->blockedBy());
        self::assertFalse($inspection->canonicalDiffers());
    }

    public function testAnInspectionWithoutLanguageNorResultIsUnspecified(): void
    {
        $client = $this->client($this->json([]));

        $inspection = $client->inspect(Property::of('https://example.com/'), 'https://example.com/');

        self::assertSame('{"inspectionUrl":"https://example.com/","siteUrl":"https://example.com/"}', $this->requests[0]['options']['body']);
        self::assertSame('VERDICT_UNSPECIFIED', $inspection->verdict);
        self::assertNull($inspection->blockedBy());
        self::assertSame([], $inspection->sitemaps);
        self::assertNull($inspection->resultLink);
    }

    /**
     * @return iterable<string, array{?string, ?string, ?CrawlBlock}>
     */
    public static function blocks(): iterable
    {
        yield 'robots.txt' => ['DISALLOWED', 'INDEXING_ALLOWED', CrawlBlock::RobotsTxt];
        yield 'robots.txt hides the tag' => ['DISALLOWED', 'BLOCKED_BY_META_TAG', CrawlBlock::RobotsTxt];
        yield 'robots.txt as an indexing state' => ['ALLOWED', 'BLOCKED_BY_ROBOTS_TXT', CrawlBlock::RobotsTxt];
        yield 'the header' => ['ALLOWED', 'BLOCKED_BY_HTTP_HEADER', CrawlBlock::HttpHeader];
        yield 'nothing' => ['ALLOWED', 'INDEXING_ALLOWED', null];
        yield 'unknown' => [null, null, null];
    }

    #[DataProvider('blocks')]
    public function testTheRuleThatBlocksAPageIsNamed(?string $robots, ?string $indexing, ?CrawlBlock $block): void
    {
        self::assertSame($block, new UrlInspection('https://example.com/', 'NEUTRAL', robotsTxtState: $robots, indexingState: $indexing)->blockedBy());
    }

    public function testAnIndexedPageAndItsCanonical(): void
    {
        self::assertTrue(new UrlInspection('https://example.com/', 'PASS')->isIndexed());
        self::assertTrue(new UrlInspection('https://example.com/', 'PASS', googleCanonical: 'https://example.com/b', userCanonical: 'https://example.com/a')->canonicalDiffers());
        self::assertFalse(new UrlInspection('https://example.com/', 'PASS', googleCanonical: 'https://example.com/b')->canonicalDiffers());
        self::assertFalse(new UrlInspection('https://example.com/', 'PASS', userCanonical: 'https://example.com/a')->canonicalDiffers());
    }

    /**
     * @return iterable<string, array{string, ?string, non-empty-string}>
     */
    public static function badInspections(): iterable
    {
        yield 'another site' => ['https://example.org/a', null, 'The address is not one of the property sc-domain:example.com.'];
        yield 'no address' => ['nothing', null, 'The address is not one phil/url reads: '];
        yield 'a bad language' => ['https://example.com/', 'français', 'A language is a BCP 47 tag, such as "fr-CA".'];
        yield 'a language with a line' => ['https://example.com/', "fr-CA\n", 'A language is a BCP 47 tag, such as "fr-CA".'];
        yield 'a language with a space' => ['https://example.com/', 'fr CA', 'A language is a BCP 47 tag, such as "fr-CA".'];
    }

    /**
     * @param non-empty-string $message
     */
    #[DataProvider('badInspections')]
    public function testABadInspectionIsRefusedBeforeAnyRequest(string $address, ?string $language, string $message): void
    {
        $client = $this->client();

        try {
            $client->inspect(Property::domain('example.com'), $address, $language);
            self::fail('The inspection was sent.');
        } catch (InvalidQuery $invalidQuery) {
            self::assertStringStartsWith($message, $invalidQuery->getMessage());
            self::assertSame(0, $invalidQuery->getCode());
        }

        self::assertSame([], $this->requests);
    }

    public function testAnErrorOfGoogleIsKeptWithItsStatusAndReason(): void
    {
        $client = $this->client(new MockResponse((string) json_encode(['error' => [
            'code' => 403,
            'message' => "\nUser does not have sufficient permission\nfor site 'sc-domain:example.com'.\u{200B}".str_repeat('é', 400),
            'status' => 'PERMISSION_DENIED',
            'errors' => [['reason' => 'forbidden', 'domain' => 'global']],
        ]]), ['http_code' => 403, 'response_headers' => ['content-type' => 'application/json']]));

        try {
            $client->sites();
            self::fail('The error was not thrown.');
        } catch (RequestFailed $requestFailed) {
            self::assertSame(403, $requestFailed->status);
            self::assertSame(403, $requestFailed->getCode());
            self::assertSame('sites.list', $requestFailed->endpoint);
            self::assertSame('PERMISSION_DENIED', $requestFailed->googleStatus);
            self::assertSame('forbidden', $requestFailed->reason);
            self::assertNull($requestFailed->retryAfter);
            self::assertTrue($requestFailed->isForbidden());
            self::assertFalse($requestFailed->isUnauthorized());
            self::assertFalse($requestFailed->isRetryable());
            self::assertStringStartsWith("Google answered sites.list with status 403 (PERMISSION_DENIED): User does not have sufficient permission for site 'sc-domain:example.com'. ééé", $requestFailed->getMessage());
            self::assertSame(300, mb_strlen(substr($requestFailed->getMessage(), \strlen('Google answered sites.list with status 403 (PERMISSION_DENIED): '))));
        }
    }

    public function testASpentQuotaIsRetryableAfterItsDelay(): void
    {
        $client = $this->client(new MockResponse('{"error":{"code":429,"status":"RESOURCE_EXHAUSTED","errors":[]}}', ['http_code' => 429, 'response_headers' => ['retry-after' => '30']]));

        try {
            $client->sites();
            self::fail('The error was not thrown.');
        } catch (RequestFailed $requestFailed) {
            self::assertSame(30, $requestFailed->retryAfter);
            self::assertNull($requestFailed->reason);
            self::assertTrue($requestFailed->isRetryable());
            self::assertFalse($requestFailed->isForbidden());
            self::assertSame('Google answered sites.list with status 429 (RESOURCE_EXHAUSTED).', $requestFailed->getMessage());
        }
    }

    /**
     * @return iterable<string, array{int, string, array<string, string>, string, ?int, bool, bool}>
     */
    public static function failures(): iterable
    {
        yield 'a 401 without JSON' => [401, 'Unauthorized', [], 'Google answered sites.list with status 401.', null, false, true];
        yield 'a 500 with a date to retry' => [500, '{"error":"oops"}', ['retry-after' => 'Wed, 21 Oct 2026 07:28:00 GMT'], 'Google answered sites.list with status 500.', null, true, false];
        yield 'a 503 of an unknown shape' => [503, '{"error":{"status":"down here","message":"","errors":[{"reason":"<b>"}]}}', ['retry-after' => '1234567'], 'Google answered sites.list with status 503.', null, true, false];
        yield 'a 499' => [499, '[]', ['retry-after' => '123456'], 'Google answered sites.list with status 499.', 123456, false, false];
    }

    /**
     * @param array<string, string> $headers
     */
    #[DataProvider('failures')]
    public function testAFailureIsReadAsFarAsItCanBe(int $status, string $body, array $headers, string $message, ?int $retryAfter, bool $retryable, bool $unauthorized): void
    {
        $client = $this->client(new MockResponse($body, ['http_code' => $status, 'response_headers' => $headers]));

        try {
            $client->sites();
            self::fail('The error was not thrown.');
        } catch (RequestFailed $requestFailed) {
            self::assertSame($message, $requestFailed->getMessage());
            self::assertSame($retryAfter, $requestFailed->retryAfter);
            self::assertSame($retryable, $requestFailed->isRetryable());
            self::assertSame($unauthorized, $requestFailed->isUnauthorized());
            self::assertNull($requestFailed->googleStatus);
            self::assertNull($requestFailed->reason);
        }
    }

    public function testATransportFailureIsUnreachable(): void
    {
        $client = $this->client(new MockResponse('', ['error' => 'Connection refused']));

        try {
            $client->sites();
            self::fail('The error was not thrown.');
        } catch (Unreachable $unreachable) {
            self::assertSame('Google did not answer the request to sites.list.', $unreachable->getMessage());
            self::assertSame(0, $unreachable->getCode());
            self::assertInstanceOf(FetchFailed::class, $unreachable->getPrevious());
        }
    }

    public function testAnAnswerCutAtTheLimitIsRefused(): void
    {
        $client = new SearchConsoleClient(new SafeHttpClient(new MockHttpClient([$this->json(['siteEntry' => array_fill(0, 100, ['siteUrl' => 'sc-domain:example.com', 'permissionLevel' => 'siteOwner'])])]), new Limits(maxBytes: 1024), self::RESOLVE), new StaticAccessToken('ya29.token'));

        $this->expectException(UnreadableAnswer::class);
        $this->expectExceptionMessageIsOrContains('The answer to sites.list cannot be read: it is longer than the limits.');

        $client->sites();
    }

    public function testAnAnswerThatIsNoJsonIsRefused(): void
    {
        $client = $this->client(new MockResponse('<html>', ['response_headers' => ['content-type' => 'application/json']]));

        try {
            $client->sites();
            self::fail('The answer was read.');
        } catch (UnreadableAnswer $unreadableAnswer) {
            self::assertSame('The answer to sites.list cannot be read: it is not JSON.', $unreadableAnswer->getMessage());
            self::assertSame(0, $unreadableAnswer->getCode());
            self::assertNotNull($unreadableAnswer->getPrevious());
        }
    }

    private function client(MockResponse ...$responses): SearchConsoleClient
    {
        $responses = array_values($responses);
        $mock = new MockHttpClient(function (string $method, string $url, array $options) use (&$responses): MockResponse {
            $this->requests[] = ['method' => $method, 'url' => $url, 'options' => $options];

            return array_shift($responses) ?? throw new LogicException('No answer is left.');
        });

        return new SearchConsoleClient(new SafeHttpClient($mock, SearchConsoleClient::limits(), self::RESOLVE), new StaticAccessToken('ya29.token'));
    }

    /**
     * @param array<string, mixed> $body
     */
    private function json(array $body): MockResponse
    {
        return new MockResponse((string) json_encode($body), ['response_headers' => ['content-type' => 'application/json']]);
    }

    /**
     * @return array<string, mixed>
     */
    private function row(string $query): array
    {
        return ['keys' => [$query], 'clicks' => 1, 'impressions' => 2, 'ctr' => 0.5, 'position' => 3];
    }

    private function body(int $request): string
    {
        $body = $this->requests[$request]['options']['body'] ?? null;
        \assert(\is_string($body));

        return $body;
    }

    private function sent(): int
    {
        return \count($this->requests);
    }

    /**
     * @return list<string>
     */
    private function headers(int $request): array
    {
        $headers = $this->requests[$request]['options']['headers'] ?? [];
        \assert(\is_array($headers));

        return array_values(array_filter($headers, \is_string(...)));
    }
}
