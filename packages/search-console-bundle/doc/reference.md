# Reference

## The bundle

| Class | Role |
|---|---|
| `PhilSearchConsoleBundle` | The bundle and its configuration `phil_search_console`. |

## Domain

| Class | Role |
|---|---|
| `Domain\ValueObject\PropertySettings` | What the copy reads of one property: its name, the property, the types of search, the dimensions, the days of the first copy and the rows kept. |
| `Domain\ValueObject\DayFigures` | The totals of one day for one type of search, provisional or final. |
| `Domain\ValueObject\Totals` | The figures of several days added up, the position weighed by the impressions. |
| `Domain\Measure` | Clicks, impressions, click rate or average position, as a widget shows them. |
| `Domain\Contract\FigureStoreInterface` | Where the copied figures are kept. |
| `Domain\Exception\SearchConsoleBundleException` | Every exception of the bundle itself. |
| `Domain\Exception\InvalidSettings` | Settings or figures out of bounds. |
| `Domain\Exception\UnknownProperty` | No property of the configuration has the name asked for. |

## Application

| Class | Role |
|---|---|
| `Application\Properties` | The properties of the configuration, by name, each with its client. |
| `Application\DailyCopy` | Copies one property into the store. |
| `Application\CopyReport` | What one copy did, type of search by type of search. |
| `Application\TypeCopy` | What one copy did for one type of search. |
| `Application\Message\CopySearchConsole` | Asks a worker to copy one property, by its name. |

## Infrastructure

| Class | Role |
|---|---|
| `Infrastructure\Doctrine\DbalFigureStore` | The figures in two tables, through Doctrine DBAL. |
| `Infrastructure\Doctrine\FigureTables` | The two tables. |
| `Infrastructure\Doctrine\FigureSchemaListener` | Adds the tables to the schema the ORM generates. |
| `Infrastructure\Memory\InMemoryFigureStore` | The figures in memory. |
| `Infrastructure\Messenger\CopySearchConsoleHandler` | Copies the property a message names. |
| `Infrastructure\Scheduler\CopyScheduleProvider` | The schedule `phil_search_console`. |
| `Infrastructure\Console\CopyCommand` | `phil:search-console:copy`. |
| `Infrastructure\Reporting\SearchConsoleMetric` | A metric of a property for `phil/reporting-bundle`. |
| `Infrastructure\Reporting\SearchConsoleSeries` | The series of a property for `phil/reporting-bundle`. |
| `Infrastructure\Reporting\SearchConsoleDays` | The days of Search Console a period covers. |

## Services

| Service | What it is |
|---|---|
| `Phil\SearchConsoleBundle\Application\Properties` | Public. |
| `Phil\SearchConsoleBundle\Application\DailyCopy` | Public. |
| `Phil\SearchConsoleBundle\Domain\Contract\FigureStoreInterface` | Public alias of the store. |
| `phil_search_console.client.<property>` | The library's `SearchConsoleClient` of a property. |
| `phil_search_console.http.api`, `phil_search_console.http.tokens` | The `SafeHttpClient` of the API and of the token endpoint, with the library's limits. |
| `phil_search_console.clock` | The clock of the copy. |
| `phil_search_console.metric.<property>.<measure>`, `phil_search_console.series.<property>` | The widgets, tagged `phil_reporting.metric_source` and `phil_reporting.series_source` with their key. |
