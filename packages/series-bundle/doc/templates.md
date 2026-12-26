# Templates

The bundle ships two Twig templates and their English and French messages, in the `phil_series` domain. It has no
route and no controller: the application renders the templates from its own controllers, which read
`SeriesNavigation` and `ReadingTracker`, and gives the address of each entry's content, which only it knows.
TwigBundle finds the templates under `@PhilSeries`.

## The table of contents

```php
return $this->render('@PhilSeries/series.html.twig', [
    'toc' => $navigation->tableOfContents($seriesId),
    'progress' => null === $member ? null : $reading->progress($member, $seriesId),
    'next_expected' => $navigation->nextExpected($seriesId),
    'entry_urls' => $urls, // entry id => address of the lesson, the article or the episode
]);
```

| Variable | What it holds |
|---|---|
| `toc` | The `TableOfContents`. Required. |
| `progress` | The `ReadingProgress` of the reader; none for a visitor, who sees no state and no progress bar. |
| `next_expected` | The date the next entry is expected, from `SeriesNavigation::nextExpected()`; none by default. |
| `entry_urls` | The address of each entry's content, by entry id; the title shows alone when absent. |
| `layout` | A layout defining the `head`, `title` and `content` blocks; `@PhilSeries/layout.html.twig` by default. |

The page shows the status of the series, its number of entries and the date the next one is expected; for a reader, a
`<progress>` bar with how many entries are read, the next one to read, or a notice once the series is read. The entries
come in an ordered list, by season when the series has some — a season without entry says so —, numbered in their
season. Each entry carries the reader's state, read, to read or locked: a locked entry has no link, and shows the date
it opens when that date is known. The `series_actions` block, above the entries, is where the application puts its
forms, to start the series or to follow it.

## Previous and next

```twig
{{ include('@PhilSeries/navigation.html.twig', {
    neighbours: neighbours,
    series_title: series.title,
    series_url: path('series', {id: series.id}),
    entry_urls: urls,
}) }}
```

| Variable | What it holds |
|---|---|
| `neighbours` | The `Neighbours` from `SeriesNavigation::neighbours()`. Required. |
| `series_title` | The title of the series, for the label of the navigation and the link to it. Required. |
| `series_url` | The address of the table of contents. Required. |
| `entry_urls` | The address of each entry's content, by entry id; the title shows alone when absent. |

The navigation links the entry before, with `rel="prev"`, the table of contents with the place of the entry — "2 of
3" —, and the entry after, with `rel="next"`; nothing at either end.

## Changing the pages

Override a template in `templates/bundles/PhilSeriesBundle/`, or extend it and fill its block. Pass `layout` to put the
page in the application's.

## The stylesheet

The bundle's layout has no inline style, so a strict content security policy holds. It loads
`bundles/philseries/series.css`, which `bin/console assets:install` publishes and AssetMapper serves too, and follows
the light or dark theme of the reader. A layout of the application may load the same sheet: its rules apply inside an
element of the class `phil-series`.
