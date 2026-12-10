<?php

declare(strict_types=1);

/*
 * The reading of Search Console answers nobody wrote: each input is read as the answer to the list of properties, to
 * a search analytics report by query and date and by hour, to the list of sitemaps and to an inspection. Each gives
 * values or UnreadableAnswer, never another exception nor a warning; every row has its keys by dimension, and its
 * counts are not negative.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\SafeHttp\SafeHttpClient;
use Phil\SearchConsole\Auth\StaticAccessToken;
use Phil\SearchConsole\DataState;
use Phil\SearchConsole\DateRange;
use Phil\SearchConsole\Dimension;
use Phil\SearchConsole\Exception\UnreadableAnswer;
use Phil\SearchConsole\Property;
use Phil\SearchConsole\SearchAnalyticsQuery;
use Phil\SearchConsole\SearchConsoleClient;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$property = Property::domain('example.com');
$queries = [
    new SearchAnalyticsQuery(DateRange::of('2026-11-01', '2026-12-04'), [Dimension::Query, Dimension::Date], dataState: DataState::All),
    new SearchAnalyticsQuery(DateRange::of('2026-12-03', '2026-12-04'), [Dimension::Hour], dataState: DataState::HourlyAll),
];

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($property, $queries): void {
    $client = new SearchConsoleClient(
        new SafeHttpClient(new MockHttpClient(static fn (): MockResponse => new MockResponse($input, ['response_headers' => ['content-type' => 'application/json']])), SearchConsoleClient::limits(), ['www.googleapis.com' => '93.184.215.20', 'searchconsole.googleapis.com' => '93.184.215.21']),
        new StaticAccessToken('token'),
    );

    try {
        $client->sites();
    } catch (UnreadableAnswer) {
    }

    foreach ($queries as $query) {
        try {
            foreach ($client->searchAnalytics($property, $query)->rows as $row) {
                if (count($row->keys) !== count($query->dimensions) || $row->clicks < 0 || $row->impressions < 0) {
                    throw new LogicException('A row does not match its query.');
                }
            }
        } catch (UnreadableAnswer) {
        }
    }

    try {
        $client->sitemaps($property);
    } catch (UnreadableAnswer) {
    }

    try {
        $client->inspect($property, 'https://example.com/')->blockedBy();
    } catch (UnreadableAnswer) {
    }
});
$config->setMaxLen(4096);
