# Search analytics

## A property

`Property::of()` reads a property as Google names it, and refuses anything else before any request:

| Property | Covers |
|---|---|
| `sc-domain:example.com` | Every address of the domain and of its subdomains, any scheme |
| `https://example.com/blog/` | The addresses under the prefix: same scheme, host and port, and a path that starts with it |

The domain is read by phil/url, in ASCII and in lowercase; the prefix too, without a query nor a fragment, ending with
a slash. `Property::domain('example.com')` gives the domain property of a host. `sites()` lists the properties of the
account, with what it may do on each (`PermissionLevel`); a property of an IP address, which phil/url refuses, is left
out.

## A query

```php
use Phil\SearchConsole\Aggregation;
use Phil\SearchConsole\DataState;
use Phil\SearchConsole\DateRange;
use Phil\SearchConsole\Dimension;
use Phil\SearchConsole\Filter;
use Phil\SearchConsole\SearchAnalyticsQuery;
use Phil\SearchConsole\SearchType;

$query = new SearchAnalyticsQuery(
    range: DateRange::of('2026-11-01', '2026-11-30'),
    dimensions: [Dimension::Page, Dimension::Country],
    type: SearchType::Web,
    filters: [Filter::contains(Dimension::Page, '/blog/'), Filter::equals(Dimension::Device, 'MOBILE')],
    aggregation: Aggregation::ByPage,
    dataState: DataState::Final,
    rowLimit: 25_000,
);
```

- **The days**: `DateRange` counts the days as Search Console does, in the time of the Pacific coast, both ends
  included. `DateRange::lastDays(28, $now)` ends on the day before `$now`, there. Google keeps sixteen months: an
  older day gives no row.
- **The dimensions**: the rows are grouped by them, each once, and each row's keys come in their order. Without a
  dimension, the report has one row, the totals. `Dimension::Hour` needs `DataState::HourlyAll`.
- **The type of search**: the web, the image, video or news tab, Discover or Google News.
- **The filters**: all of them must hold, 20 at most; each compares a dimension — never the date nor the hour, which
  the range bounds — with an expression of 4,096 bytes at most, by equality, containment or a regex in RE2 syntax,
  which Google reads.
- **How results are counted**: by property, each search once, or by page, each page it showed; `Auto` lets Google
  choose.
- **The page of rows**: 1 to 25,000 rows, from `startRow`.

A query that breaks one of these rules throws `InvalidQuery` before any request.

## Reading the rows

`searchAnalytics()` reads one page. `rows()` reads page after page, from the query's first row, until a page is not
full or `$maxRows` rows are read, 50,000 by default, about what Google gives a day for a property and a type of
search. Each page is a request, which Google's quota counts.

```php
foreach ($client->rows($property, $query) as $row) {
    $row->key(Dimension::Page);   // as Google gives it
    $row->clicks;
    $row->impressions;
    $row->ctr;                    // from 0 to 1
    $row->position;               // average, from 1
    $row->provisional;
}
```

Each key is kept as Google gives it: a page address is not normalized, a query is not folded. An application that
merges two addresses of one page keeps both, and decides how. The rarest queries are left out by Google for privacy:
the totals of a report without the query dimension count them, the rows by query do not, and the package does not try
to rebuild them.

## Provisional days

With `DataState::Final`, the default, a report counts only the days Google has closed, two or three days behind. With
`DataState::All` or `HourlyAll`, it counts the latest days too, and Google says which is the first one whose figures
may still change: `firstIncompleteDate`, or `firstIncompleteHour`. The package marks `provisional`:

- a row of a day, or an hour, from that one;
- a row without a day nor an hour, when the query's range reaches that day: its sums count provisional figures.

## Copying the figures each day

Since Google keeps sixteen months, an application that wants more copies the rows. A daily copy:

1. reads the days since the last final day it holds, with `DataState::All`, grouped at least by `Dimension::Date`;
2. writes each row, by its keys, over the one it held, provisional or not;
3. remembers the last day none of whose rows is provisional, where the next copy starts.

A row once final does not change; a provisional row is replaced at the next copy.
