# Timelines

A timeline is declared in the configuration: its name, its title, its sources, its threads and its eras. `Chronology`
puts its entries in order; the templates show them.

## Entries

An `Entry` is what happened, when, until when, on which thread, where, and the page that tells more:

```php
use Phil\TimelineBundle\Domain\FuzzyDate;
use Phil\TimelineBundle\Domain\ValueObject\Entry;
use Phil\TimelineBundle\Domain\ValueObject\Place;

new Entry(
    'conference-2024',
    'A talk on timelines',
    FuzzyDate::parse('2024-05-14'),
    end: FuzzyDate::parse('2024-05-16'),
    thread: 'talks',
    summary: 'Three days in Montreal.',
    url: '/talks/2024',
    place: new Place('montreal', 'Montreal', 45.50, -73.57),
);
```

| Part | Rule |
|---|---|
| Identifier | A letter or a digit, then up to 63 letters, digits, `.`, `_`, `:` or `-`; unique in its source |
| Title | 1 to 200 characters, trimmed |
| End | Not before the start |
| Thread | An identifier; a thread the timeline does not declare puts the entry with the entries of none |
| Summary | 1 to 1,000 characters, trimmed |
| Address | A path of the site, starting with a single `/`, or an `http` or `https` address; never `javascript:`, `//host` nor a backslash |
| Place | An identifier, a label, and a latitude and a longitude together or neither |

## Sources

A source gives the entries of a timeline. Every service that implements `EntrySourceInterface` is one, under the name
it gives: the bundle tags it `phil_timeline.source` by autoconfiguration.

```php
use Phil\TimelineBundle\Domain\Contract\EntrySourceInterface;
use Phil\TimelineBundle\Domain\FuzzyDate;
use Phil\TimelineBundle\Domain\ValueObject\Entry;

final readonly class TalkSource implements EntrySourceInterface
{
    public function __construct(private TalkRepository $talks)
    {
    }

    public function name(): string
    {
        return 'talks';
    }

    public function entries(string $timeline, int $limit): iterable
    {
        foreach ($this->talks->latest($limit) as $talk) {
            yield new Entry('talk-'.$talk->id, $talk->title, FuzzyDate::fromDateTime($talk->givenAt), thread: 'talks');
        }
    }
}
```

`Chronology` asks each source of a timeline for one entry more than the timeline shows, and reads no more than that
even when a source gives more. It sorts the entries of every source by date, keeps the earliest, and says in
`TimelineView::$truncated` that there were more. Two entries of the same date keep the order of the timeline's sources,
then the order their source gave. A source that gives an identifier twice keeps the first.

A timeline that names a source no service gives fails when it is shown, with `InvalidTimeline`; two sources of the same
name fail too.

## Eras and threads

An era is a period with a start and an end, or no end while it lasts. An era of a thread holds only the entries of that
thread; an era without one holds the entries of every thread. An entry falls in the first era, by start, whose span
holds the minute its date sorts at, so that a page shows it once even where eras overlap; the others are the entries
outside every era.

A thread is a line that runs beside the others. `TimelineView::$lanes` gives one lane per declared thread, in their
order, then, when there are any, the entries of no thread or of a thread the timeline does not declare.

## The entries written by hand

The store keeps the entries written into a timeline, under the source name `entered`. With `store: doctrine`, they are
rows of the table `phil_timeline_entry`, ordered by an index on the minute their date sorts at; with `store: memory`,
they live as long as the process.

```php
use Phil\TimelineBundle\Domain\Contract\EntryStoreInterface;

$store->save('career', $entry);       // in place of the entry of the same identifier
$store->find('career', 'thesis');
$store->remove('career', 'thesis');   // whether it was there
$store->clear('career');              // how many there were
```

A row read back is checked by the rules of an entry again: a row changed by hand into a value the bundle does not
write, such as an address `javascript:`, is refused with `StoredEntryUnreadable`.

## The templates

`timeline()` writes a timeline as ordered lists, readable without a script and by a screen reader:

```twig
{{ timeline('career') }}
{{ timeline('career', {by: 'thread', level: 3, title: 'My path'}) }}
```

| Option | Default | What it does |
|---|---|---|
| `by` | `era` | `era`: each era a heading and its entries, then the entries outside every era; `thread`: each thread a heading and its entries |
| `level` | `2` | The level of the timeline's heading, from 1 to 6; the eras and the threads are one level below, 6 at most |
| `title` | the timeline's | The heading |

Each entry is an `li` of `data-slot` `timeline-item` with its identifier, `timeline-<timeline>-<source>-<entry>`, and
its thread and its place in `data-thread` and `data-place`. Its date is a `time` whose `datetime` HTML reads, or a
`span` when HTML cannot say it: a season, a decade, a century, a year before year 1, or a span. Its title links to its
page when it has one. Every value is escaped.

An application that writes its own markup takes the entries from `timeline_view()`, and the words from
`timeline_date`, `timeline_span()` and `timeline_text()`:

```twig
{% set view = timeline_view('career') %}
{% for item in view.items %}
    {{ item.entry.title }}, {{ timeline_span(item.entry.date, item.entry.end) }}
{% endfor %}
{{ '1820~'|timeline_date('fr') }}
```

## The chronicle view

With `chronicle: true`, `timeline_chronicle()` tells a timeline by place: each place a heading and the ordered list of
its entries, the places in the order of their first entry, then the entries without a place.

```twig
{{ timeline_chronicle('campaign', {level: 2}) }}
```

Two entries are at the same place when their places have the same identifier; the first entry gives the place its
label and its coordinates. A place with coordinates carries them in `data-latitude` and `data-longitude`, for a map to
read and to center on, and the entries of the place carry `data-place`, for a map to light the place of an entry. The
bundle ships no script: a map of the application reads these attributes. `timeline_chronicle_view()` gives the
`ChronicleView` to a template of the application.
