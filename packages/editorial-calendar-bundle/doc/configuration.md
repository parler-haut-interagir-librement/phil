# Configuration

The bundle's configuration lives under `phil_editorial_calendar`:

```yaml
# config/packages/phil_editorial_calendar.yaml
phil_editorial_calendar:
    time_zone: America/Toronto
    first_day: 7
    review: { minimum_spacing: 3600, maximum_gap: 604800 }
    publisher: App\Editorial\ArticlePublisher
    contents: App\Editorial\Articles
    authors: App\Editorial\Writers
    feed: { domain: example.org }
```

| Option | Default | What it does |
|---|---|---|
| `enabled` | `true` | Registers the bundle's services; `false` registers none. |
| `entity_manager` | `default` | The Doctrine entity manager of the tables. The bundle maps its entities on the default one: with another, map its directory `src/Domain/Model` there yourself. |
| `layout` | `@PhilEditorialCalendar/layout.html.twig` | The template the pages extend, with the blocks `title` and `content`; by default, that of `phil/ux-kit-bundle`. |
| `time_zone` | `null` | The time zone people plan in; the one of PHP when null. |
| `first_day` | `1` | The first day of a week, from 1 for Monday to 7 for Sunday. |
| `max_entries` | `1000` | How many items alone, and how many batches, a period shows at most; 5,000 at most. Past it, the page says so and reports no conflict. |
| `per_page` | `50` | How many items or batches a page of a list has; 200 at most. |
| `review.minimum_spacing` | `0` | The seconds wanted at least between two publications; 0 to ignore their spacing. |
| `review.maximum_gap` | `null` | The seconds without a publication beyond which a gap is reported; none when null. |
| `publisher` | `null` | A `ContentPublisher` that publishes the contents; when null, nothing goes out alone. |
| `max_attempts` | `3` | How many times a due publication is tried before it waits for a person; 20 at most. |
| `transitions` | `null` | A `TransitionReader` of the transitions shown beside the items; those of `phil/scheduled-transitions-bundle` when null. |
| `contents` | `null` | A `ContentLibrary` that gives the titles and the addresses of the contents. |
| `authors` | `null` | An `AuthorDirectory` that gives the names of the authors. |
| `access` | `null` | A `CalendarAccess` that says who sees, plans and publishes; the voters when null. |
| `feed.domain` | `null` | The host name in the identifiers of the events, written as is, never an environment variable; no secret address is given when null. |
| `feed.name` | `Editorial calendar` | The name of the calendar in the application that subscribes. |

The services are named by their identifier; their interfaces are in [Extension points](extension-points.md).

Changing `feed.domain` gives every event another identifier: a calendar application may then show each of them twice for
a while.
