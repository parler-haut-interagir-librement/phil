# Searching

```php
$result = $search->search('games', SearchQuery::of(
    'jeu de rôle',
    ['locale' => 'fr', 'genre' => ['jdr', 'plateau']],
    limit: 20,
    offset: 40,
    facets: ['genre', 'year'],
));
```

| Part | What it is |
|---|---|
| The text | Words a document must all hold, without regard to case; each word, or phrase, may have alternatives from the [synonyms](synonyms.md) |
| The filters | Field and value pairs a document must all have; a list of values is any of them; a list field of a document holds the value among its values; a value is compared as it is, accents, slashes and quotes included; a list holds 1 to 100 values |
| `limit`, `offset` | A page of 1 to 1000 documents, from 0 |
| `facets` | The filter fields whose values are counted, 20 at most |
| `language` | The language of the words, `fr` or `fr-CA`, for their synonyms; by default that of the filter `locale` when it is one value |

`SearchResult::$ids` holds the identifiers found, best first, and `$total` how many there are in all. An index name
that is not one — 1 to 64 lower-case letters, digits or `_`, starting with a letter — is refused with
`InvalidSearch` before any adapter sees it, so a name taken from a request never reaches a path or a URL.

## What the person may see

The index may be older than the resources: a page turned private, or deleted, is in it until the index learns of it,
after the relay of the outbox. A provider that also implements `VisibleDocuments` is asked, at each search, which of
the documents found on the page the person asking may still see; the others are left out of `$ids`, and `$total` counts
them as gone. The counts of the facets stay those of the index until it is updated. See
[`VisibleDocuments`](extension-points.md#visibledocuments).

## Today, in the person's time zone

"Today" for a reader in Montréal is still Saturday when the server is already on Sunday. `Day::at($clock->now(), $zone)`
is the day of the person, `$zone` their time zone:

| Field of the document | Indexed as | Filtered by |
|---|---|---|
| A calendar date, an event on Saturday | `2026-12-19` | `$day->date()` |
| An instant, a post published Saturday at 22:00 | `Day::quarterOf($publishedAt)`, its quarter of an hour in UTC, `2026-12-20T03:00Z` | `$day->quarters()`, the quarters the day covers, 92 to 100 with summer time |

```php
$today = Day::at($clock->now(), new DateTimeZone($user->timeZone));
$events = $search->search('events', SearchQuery::of('', ['date' => $today->date()]));
$posts = $search->search('posts', SearchQuery::of('', ['published' => $today->quarters()]));
```

Every time zone in use starts on a quarter of an hour, so the quarters of a day match its bounds exactly; a midnight
that summer time skips starts the day at the first instant that exists.

## Facets

`SearchResult::facet('genre')` gives the values of a facet as `FacetValue` — `$value`, always text, and `$count` —,
most found first, then by value, 100 at most; a facet with no value found gives none. Each facet is counted among the
documents the query finds once the filter of that same facet is left out: a visitor who chose `jdr` still sees how
many `plateau` would find, and choosing it widens the results instead of emptying them.

| Adapter | How facets are counted |
|---|---|
| `dbal` | On the rows the search reads, in PHP |
| `meilisearch` | Meilisearch's facet distribution; a facet whose filter is set is counted by one more query without that filter, the queries sent together to `/multi-search` |
| `loupe` | Loupe's facet distribution, one more search without hits per facet whose filter is set; a facet Loupe has never seen as a filter gives no value |

## Ranking

With `dbal`, a document is ranked by how often the terms, and their alternatives, come in it, then by identifier; a
search with words, filters or facets reads every candidate row, a search with none of them reads one page and counts
the rest in SQL. With Meilisearch and Loupe, by the engine's own ranking, its typo tolerance included; Loupe, like
`dbal`, finds a document only when it holds every word.

## schema.org

```php
$data = SearchActionSchema::of('https://example.com/', 'https://example.com/search?q={search_term_string}', 'Le site');
```

A `WebSite` whose `potentialAction` is a `SearchAction` on the site's own results page, so that an engine can offer
a search box that lands there. The results URL holds `{search_term_string}` where the words go; one without it is
refused. Print it on the home page as JSON-LD, with `JSON_HEX_TAG`.
