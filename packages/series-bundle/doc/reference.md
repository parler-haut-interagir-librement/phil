# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Phil\SeriesBundle\PhilSeriesBundle` | The bundle: its configuration `phil_series` and its services. |
| `Phil\SeriesBundle\Application\SeriesCatalog` | The series: create, get, retitle, change status, announce a cadence, set how entries open, remove. Public service. |
| `Phil\SeriesBundle\Application\SeriesSeasons` | The seasons of a series: add, get, list, retitle, move before or after, remove. Public service. |
| `Phil\SeriesBundle\Application\SeriesEntries` | The entries of a series: add, get, find, retitle, schedule, move before, after or to a season, remove. Public service. |
| `Phil\SeriesBundle\Application\SeriesNavigation` | Table of contents, previous and next, the entries of a target, the next entry expected. Public service. |
| `Phil\SeriesBundle\Application\ReadingTracker` | A member's starts, readings and progress. Public service. |
| `Phil\SeriesBundle\Application\ReaderPrivacy` | Export and erasure of a member. Public service. |
| `Phil\SeriesBundle\Application\SeriesJsonLd` | The structured data of schema.org of a series and of an entry. Public service. |
| `Phil\SeriesBundle\Application\TableOfContents` | A series, its seasons and its entries by place. |
| `Phil\SeriesBundle\Application\Neighbours` | An entry with the ones before and after it. |
| `Phil\SeriesBundle\Application\ReadingProgress` | A member's progress in a series. |
| `Phil\SeriesBundle\Application\EntryProgress` | The state of one entry for a member. |
| `Phil\SeriesBundle\Domain\ValueObject\Target` | A target: a type and an identifier, and its key `type:id`. |
| `Phil\SeriesBundle\Domain\Enum\SeriesStatus` | Ongoing, paused or finished. |
| `Phil\SeriesBundle\Domain\Enum\Unlock` | How the entries open: `Open`, `Sequential`, `Drip`. |
| `Phil\SeriesBundle\Domain\Enum\EntryState` | Read, open or locked. |
| `Phil\SeriesBundle\Domain\Model\Series` | A series: title, status, cadence, way of opening. Entity `phil_series`. |
| `Phil\SeriesBundle\Domain\Model\Season` | A season and its place. Entity `phil_series_season`. |
| `Phil\SeriesBundle\Domain\Model\Entry` | An entry: target, title, place, season, date. Entity `phil_series_entry`. |
| `Phil\SeriesBundle\Domain\Model\Reading` | A member read a target. Entity `phil_series_reading`. |
| `Phil\SeriesBundle\Domain\Model\SeriesStart` | The day a member started a series. Entity `phil_series_start`. |
| `Phil\SeriesBundle\Domain\Contract\SeriesRepositoryInterface` | Where the series and the readings are kept. |
| `Phil\SeriesBundle\Domain\Identifier` | The rules and bounds of the values the package keeps. |
| `Phil\SeriesBundle\Domain\Calendar` | Durations added to a date on the calendar. |
| `Phil\SeriesBundle\Domain\Event\EntryAdded` | An entry was added to a series. |
| `Phil\SeriesBundle\Domain\Event\SeriesStatusChanged` | The status of a series changed. |
| `Phil\SeriesBundle\Domain\Event\SeriesFinished` | A member read the last entry of a series. |
| `Phil\SeriesBundle\Domain\Exception\SeriesExceptionInterface` | Every exception of the package. |
| `Phil\SeriesBundle\Domain\Exception\InvalidSeries` | A value breaks the rules of the package. |
| `Phil\SeriesBundle\Domain\Exception\SeriesNotFound` | No series, season or entry by that identifier, or no entry for a target. |
| `Phil\SeriesBundle\Domain\Exception\SeriesRuleBroken` | Too many entries or seasons, or a season removed while it holds entries. |
| `Phil\SeriesBundle\Domain\Exception\TargetNotAllowed` | A type not accepted, a target already in the series, or a reading of a target of no series. |
| `Phil\SeriesBundle\Infrastructure\Doctrine\DoctrineSeriesRepository` | The store in Doctrine. |
| `Phil\SeriesBundle\Infrastructure\Doctrine\BinaryKeysListener` | The identifiers in `utf8mb4_bin` on MySQL and MariaDB, at the ORM's `loadClassMetadata`. |
| `Phil\SeriesBundle\Infrastructure\Memory\InMemorySeriesRepository` | The store in memory, for tests. |
| `Phil\SeriesBundle\Infrastructure\Privacy\SeriesPrivacy` | The module `series` of phil/privacy-bundle: a member's starts and readings exported and erased. Registered when that bundle is installed. |
| `Phil\SeriesBundle\Infrastructure\Follow\NotifySeriesFollowers` | Publishes an activity on the series for phil/follow-bundle at each new entry. Registered when that bundle is. |

| Template | Role |
|---|---|
| `@PhilSeries/series.html.twig` | The table of contents, with the reader's progress. |
| `@PhilSeries/navigation.html.twig` | The links previous and next of an entry. |
| `@PhilSeries/layout.html.twig` | The bundle's own layout. |
