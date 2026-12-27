# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Give entries to timelines | Implement `EntrySourceInterface`; autoconfiguration tags the service `phil_timeline.source` |
| Keep the entries written by hand elsewhere | Alias `EntryStoreInterface` to your own service, with `store` set to `doctrine` or `memory` |
| Change the texts | Translate the keys of the domain `phil_timeline` in the application's translations |
| Change the markup | Override `@PhilTimeline/timeline.html.twig`, `@PhilTimeline/chronicle.html.twig` or `@PhilTimeline/_items.html.twig` in `templates/bundles/PhilTimelineBundle/`, or write your own from `timeline_view()` |

## The texts

| Key | English |
|---|---|
| `date.circa`, `date.before`, `date.after` | `c. %date%`, `before %date%`, `after %date%` |
| `date.decade`, `date.century`, `date.bce` | `%year%s`, `%ordinal% century`, `%date% BCE` |
| `date.spring`, `date.summer`, `date.autumn`, `date.winter` | `spring %year%`, `summer %year%`, `autumn %year%`, `winter %year%` |
| `date.spring.within` and the three others | The season after other words, "before spring 2001": `spring %year%`, with its article in French |
| `date.span`, `date.since` | `%start% to %end%`, `since %start%` |
| `date.span.season` | `%start% to %end%`, when the end is a season |
| `timeline.empty`, `timeline.truncated` | `Nothing on this timeline yet.`, `Only the first %count% entries are shown.` |
| `timeline.unthreaded`, `timeline.outside_eras` | `Other entries`, `Outside the periods` |
| `timeline.thread`, `timeline.place`, `chronicle.unplaced` | `Thread: %thread%`, `Place: %place%`, `Without a place` |
