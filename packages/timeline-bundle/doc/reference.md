# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Phil\TimelineBundle\PhilTimelineBundle` | The bundle: its configuration `phil_timeline` and its services. |
| `Domain\FuzzyDate` | A date to the minute, day, month, season, year, decade or century, with its qualifier; its text, its minutes, its order. |
| `Domain\Precision` | How much of a date is known, from `Century` to `Minute`. |
| `Domain\Season` | A season by its EDTF code, in the north or in the south, and the months it covers. |
| `Domain\Qualifier` | `Exact`, `Circa`, `Before` (on or before) or `After` (on or after). |
| `Domain\Rules` | The rules of identifiers, texts and addresses. |
| `Domain\ValueObject\Entry` | A dated entry: identifier, title, date, end, thread, summary, address, place. |
| `Domain\ValueObject\Era` | A period of a timeline, of every thread or of one. |
| `Domain\ValueObject\Thread` | A line of a timeline, identifier and label. |
| `Domain\ValueObject\Place` | Where an entry happened, with its coordinates or none. |
| `Domain\ValueObject\Timeline` | A timeline: name, title, sources, threads, eras, the most entries shown. |
| `Domain\Contract\EntrySourceInterface` | A source of entries, under its name. |
| `Domain\Contract\EntryStoreInterface` | The store of the entries written by hand. |
| `Domain\Exception\InvalidDate`, `InvalidTimeline`, `TimelineNotFound` | A date not read, a value that breaks a rule, a timeline not declared; all `TimelineExceptionInterface`. |
| `Application\Chronology` | Reads the sources of a timeline and puts its entries in order; `view()` and `chronicle()`. |
| `Application\TimelineCatalog` | The timelines declared, by name. |
| `Application\TimelineView` | A timeline to show: its items in order, by era (`$eras`, `$loose`), by thread (`$lanes`), `$truncated`. |
| `Application\Item`, `EraSection`, `Lane` | An entry with its source and thread; an era and its items; a thread and its items. |
| `Application\ChronicleView`, `PlaceEntries` | The timeline by place; a place and its items. |
| `Application\StoredEntries` | The source `entered`, over the store. |
| `Application\DateWriter` | Says a date or a span in a locale. |
| `Application\Texts` | The texts of the domain `phil_timeline`, from the translator or the bundle's catalogs. |
| `Infrastructure\Memory\InMemoryEntryStore` | The store `memory`. |
| `Integration\Doctrine\DbalEntryStore` | The store `doctrine`, on Doctrine DBAL. |
| `Integration\Doctrine\TimelineTables` | The table of the store, under its prefix. |
| `Integration\Doctrine\TimelineSchemaListener` | Adds that table to the schema the ORM generates. |
| `Integration\Doctrine\Exception\StoredEntryUnreadable` | A row of the table that holds a value the bundle does not write. |
| `Integration\Twig\TimelineExtension` | `timeline()`, `timeline_view()`, `timeline_span()`, `timeline_text()`, `timeline_date`. |
| `Integration\Twig\ChronicleExtension` | `timeline_chronicle()`, `timeline_chronicle_view()`, with `chronicle: true`. |

## Services

| Service | Public | |
|---|---|---|
| `Application\Chronology` | yes | |
| `Application\TimelineCatalog` | yes | |
| `Application\DateWriter` | yes | |
| `Domain\Contract\EntryStoreInterface` | yes | With `store` set to `doctrine` or `memory` |
