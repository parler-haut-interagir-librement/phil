# Copying the figures

Google keeps sixteen months of Search Console figures, and answers each request against a quota. `DailyCopy` copies
them into the store, one property at a time, so that the history outlives Google's and a dashboard reads its own
tables.

## What a copy reads

For each type of search of the property, a copy reads the days from the one after the latest final day held to
yesterday — Search Console's yesterday, on the Pacific coast. The first copy reads the `initial_days` up to yesterday,
and so does a copy stopped for longer than that.

It asks Google twice per type of search:

1. the totals, grouped by day alone: clicks, impressions, click rate and average position of each day, counting the rare
   queries Google leaves out of the detailed rows;
2. the detailed rows, grouped by day and by the `dimensions` of the property, page after page, the most clicked first,
   until `max_rows` rows are read. Without dimensions, this request is not made.

Both ask for the `all` data state, so that the latest days come too.

## What a copy keeps

Each day of the range is written whole: its totals and its detailed rows replace what the store held of it, in one
transaction with Doctrine. A day without impressions has no row in Google's answer; it is kept with zeros, so that the
next copy knows it read it.

The keys of a row are kept exactly as Google gave them — a page address is not normalised, a query is not folded —
with their dimension names, the date among them. Rows Google masks for privacy are not rebuilt.

## Provisional days

Google counts the latest two or three days again before it closes them. A copy keeps them, marked `provisional`, and
the next copy starts on the day after the latest final one: it reads the provisional days again and replaces them. A
final day is never read again.

`TypeCopy::lastFinalDay` tells where the next copy will start; `FigureStoreInterface::lastFinalDay()` gives the same
from the store.

## The detailed rows cut at the limit

The detailed rows of a range come most clicked first: when `max_rows` cuts them, the rows dropped are the least clicked
of the whole range, and `TypeCopy::truncated` says so. The totals of each day are never cut.

## Running a copy

| How | What it does |
|---|---|
| The schedule `phil_search_console` of Symfony Scheduler | Sends a `CopySearchConsole` naming each property whose `schedule` is enabled, every `every` from `from`. Run `messenger:consume scheduler_phil_search_console`. |
| `CopySearchConsole` sent on a bus | `CopySearchConsoleHandler` copies the property it names. |
| `bin/console phil:search-console:copy [property…]` | Copies the properties named, or every property, now, and says what each wrote. |
| `DailyCopy::copy($name)` | The same, from the application's code. |

The message carries the property's name, nothing else. The handler fails a message for good when another try cannot
mend it — a property no longer configured, a key Google refuses, a consent withdrawn, a request Google refuses without
asking to retry —, and lets Messenger try again when a quota is spent or Google is out of reach. The days written
before a failure stay.

## Forgetting a property

`FigureStoreInterface::forget($name)` removes every figure of a property, every type of search: after its owner
withdrew access, say. The configuration names the properties; renaming one starts its figures afresh.

## The widgets

When `phil/reporting-bundle` is installed, each property whose `widgets` is enabled gives its dashboards:

| Key | Kind | What it shows |
|---|---|---|
| `search_console.<property>.clicks` | Metric | The clicks of the period. |
| `search_console.<property>.impressions` | Metric | The impressions of the period. |
| `search_console.<property>.ctr` | Metric, percentage | The clicks divided by the impressions of the period. |
| `search_console.<property>.position` | Metric | The average position, each day weighed by its impressions. |
| `search_console.<property>` | Series | The clicks and impressions day by day; a day not copied has no value. |

They show the web search when it is copied, the first type of search otherwise. A period covers the days of Search
Console by their dates, from the date of its start to the date of its last second in the dashboard's time zone: the
dashboard's 1st of December is Search Console's 1st of December. A series longer than a chart holds shows its latest
500 days.

```yaml
# config/packages/phil_reporting.yaml
phil_reporting:
    dashboards:
        seo:
            title: Search
            widgets:
                - { metric: search_console.site.clicks, compare: true }
                - { metric: search_console.site.position }
                - { series: search_console.site, chart: line }
```
