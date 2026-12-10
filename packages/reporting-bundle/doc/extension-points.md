# Extension points

Every port lives in `Phil\ReportingBundle\Application\Contract`. Until the first release, each may still change; it
is stable from 1.0.

## `MetricSource` and `SeriesSource`

The data-source port: how a bundle or the application contributes a figure or series to the dashboards. See
[Sources](sources.md).

```php
interface MetricSource
{
    public static function key(): string;

    public function title(): string;

    public function metric(Period $period): Metric;
}

interface SeriesSource
{
    public static function key(): string;

    public function title(): string;

    public function series(Period $period): SeriesSet;
}
```

## `ReportDefinition`

A report: its columns and its rows for a request. See [Reports](reports.md).

## `ChartedReport`

A report that has a chart, which the `mail` delivery puts in its e-mail as a PNG image: `chart()` gives a
`ReportChart`, the key of a series source, a `ChartType` and a title. See [Reports](reports.md#the-chart-of-a-report-in-its-e-mail).

## `TrainingSource`, `UnitDirectory` and `PayrollSource`

The ports of the training reports, each a single service the application aliases: the activities of its learning
system, in a currency; the path of an organisational unit from its root; the payroll of a period. Without a
`TrainingSource`, the training reports are not registered; the two others are optional. See
[Training hours and costs](training.md) and [The 1 % of payroll template](quebec-one-percent.md).

```php
interface TrainingSource
{
    public function currency(): string;

    /** @return iterable<TrainingActivity> */
    public function activities(Period $period): iterable;
}

interface UnitDirectory
{
    /** @return list<UnitNode> */
    public function path(string $unit): array;
}

interface PayrollSource
{
    public function payroll(Period $period): ?int;
}
```

## `ReportFormat`

A file format beside CSV, TSV and JSON: its key, media type and extension, and how it writes the headings and the rows
to a `ReportStream` as they come. A format that needs every row before it writes — a spreadsheet — keeps the bound of
`max_rows` in mind. A format that writes as the rows come gathers them in a buffer of a few kilobytes, as the JSON
format does: one write per row costs one system call per row on a file, the output or a response body.

```php
final readonly class MarkdownFormat implements ReportFormat
{
    public static function key(): string { return 'md'; }

    public function mediaType(): string { return 'text/markdown; charset=UTF-8'; }

    public function extension(): string { return 'md'; }

    public function write(ReportStream $stream, array $columns, iterable $rows): void
    {
        $stream->write('| '.implode(' | ', $columns)." |\n");

        foreach ($rows as $row) {
            $stream->write('| '.implode(' | ', array_map(strval(...), $row))." |\n");
        }
    }
}
```

## `ReportDelivery`

A way the file reaches its recipients beside `mail` and `notification`: a shared drive, a chat upload. It receives
the job, the `StoredExport` and the file as a `ReportStream` read from its start, and runs in the worker. An exception it
throws is retried by Messenger, the job kept.

## `JobStore` and `ExportStore`

The two halves of the claim check. Alias them to services of the application to keep the jobs and the files
elsewhere than the local directory — a database table, an object storage shared by several machines:

```yaml
services:
    Phil\ReportingBundle\Application\Contract\JobStore: '@app.reporting.job_store'
    Phil\ReportingBundle\Application\Contract\ExportStore: '@app.reporting.export_store'
```

`ReportJob::toArray()` and `ReportJob::fromArray()` give a job store the JSON to keep and read it back. A store throws
`JobUnavailable` for an identifier it holds nothing under, and ignores the removal of one. An export store reads the
file from a `ReportStream` and gives it back as another from `open()`, which the caller closes; `ReportStream::of()`
wraps what `fopen()` returns. A store that cannot write a file whole throws `ExportFailed` and keeps nothing: the
job stays, for Messenger to retry. `ReportStream::close()` throws `ExportFailed` when the stream cannot be flushed and
closed.

## `ScheduledRunLog`

The run each schedule last queued its report for: its period and the moment it was due. Alias it to a service of the application when the workers of the
schedule run on machines that share no directory:

```yaml
services:
    Phil\ReportingBundle\Application\Contract\ScheduledRunLog: '@app.reporting.scheduled_runs'
```

`claim()` notes the run and says whether it was not the schedule's last one already, atomically: of two workers
claiming the same run, one gets `true`. `release()` forgets the run only when it is still the schedule's last one. A
run without a due moment, dispatched by hand, is told apart by its period alone.

## The rasterizer

The PNG charts are drawn by the `Phil\SvgChart\Contract\Rasterizer` service: `ResvgRasterizer` when the `resvg`
extension is loaded and `png.fonts` lists a file. With no fonts listed, an application that draws PNG images otherwise
registers its own service under that interface, and the charts, the downloads and the e-mails use it.

## Registration

With autoconfiguration, a service implementing one of `MetricSource`, `SeriesSource`, `ReportDefinition`,
`ReportFormat` or `ReportDelivery` is tagged `phil_reporting.metric_source`, `phil_reporting.series_source`,
`phil_reporting.report`, `phil_reporting.format` or `phil_reporting.delivery`, and found by its `key()`, or by the
`key` its tag names. A tagged service that does not implement the interface of its tag stops the container's
compilation.

## The event

`ReportExported` is dispatched through the PSR-14 dispatcher, when there is one, once a job is exported: the
identifiers of the job and of the file, and whether it was delivered.

## The templates

The templates of the components are `@PhilReporting/components/Dashboard.html.twig`, `Metric.html.twig`,
`Chart.html.twig` and `_table.html.twig`; override them under `templates/bundles/PhilReportingBundle/` as any bundle's.
The labels are in the `phil_reporting` translation domain.
