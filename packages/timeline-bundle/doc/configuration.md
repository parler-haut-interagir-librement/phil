# Configuration

The bundle's configuration lives under `phil_timeline`:

```yaml
# config/packages/phil_timeline.yaml
phil_timeline:
    enabled: true
    store: doctrine
    connection: default
    table_prefix: phil_timeline_
    chronicle: true
    timelines:
        career:
            title: 'Career'
            sources: [entered, talks]
            max_entries: 500
            threads:
                work: 'Work'
                talks: 'Talks'
            eras:
                - { id: studies, title: 'Studies', start: '1994', end: '1999' }
                - { id: freelance, title: 'Freelance', start: '2012-04', end: ~, thread: work }
```

| Option | Default | What it does |
|---|---|---|
| `enabled` | `true` | Registers the bundle's services; `false` registers none. |
| `store` | `none` | Where the entries written by hand are kept: `doctrine`, `memory` for tests, or `none` when every timeline reads only sources of the application. |
| `connection` | `default` | The DBAL connection of the store `doctrine`. |
| `table_prefix` | `phil_timeline_` | The prefix of the table of the store `doctrine`: a lowercase letter then up to 39 lowercase letters, digits or `_`. |
| `chronicle` | `false` | Registers the chronicle view and its Twig functions. |
| `timelines` | `{}` | The timelines, by name: a lowercase letter, then up to 63 lowercase letters, digits, `_` or `-`. |

Each timeline:

| Option | Default | What it does |
|---|---|---|
| `title` | required | Its title, the heading of its templates. |
| `sources` | `[entered]` | The names of the sources its entries come from, in order; `entered` is the store's. |
| `max_entries` | `500` | The most entries it shows, from 1 to 10,000; each source is read up to one entry more. |
| `threads` | `{}` | Its threads, identifier and label, in the order they are shown. |
| `eras` | `[]` | Its eras: `id`, `title`, `start`, `end` (`~` while it lasts) and `thread` (`~` for every thread). |

The start and the end of an era are dates in the notation of [Dates](dates.md).

## What stops the build

The configuration is read when the container is built, so that a mistake stops the build rather than the first page
that shows a timeline: a name, a title or an identifier outside its rule, a date the notation does not read, an era that
ends before it starts or names a thread its timeline does not have, a thread or an era named twice, a wrong prefix, and
a timeline that reads `entered` while `store` is `none`.
