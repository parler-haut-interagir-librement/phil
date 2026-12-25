# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/search-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.6.0-alpha.

### Changed

- **Break.** The bundle requires `phil/ux-kit-bundle` 0.11, whose bundle is to be registered, and names the recipes with
  its `phil_ux_kit()`. The option `phil_search.kit_subdirectory`, the class `KitComponents` and
  the method `kit()` of the component are gone: write `phil_ux_kit.components.subdirectory` in place of the option, and
  `phil_ux_kit()` in place of `this.kit()` in a template that replaces one of the bundle.
- The recipes the templates call are declared in `composer.json`: the kit logs those the application has not installed,
  with the commands that install them.
- The development requirements name `phil/bench`, which runs the benchmarks.

## 0.5.1-alpha - 2026-12-22

### Changed

- The development requirements take `phil/outbox-bundle` 0.3, the minor version published on 2026-12-18, and no earlier
  one.
- The development requirements take `phil/ux-kit-bundle` 0.10, the minor version released with it, and no earlier one.
- A test holds a search to its number of queries, so that no query is added for each row. The development requirements
  take `phil/dev-tools`, whose `QueryBudget` counts them.

### Security

- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.

## 0.5.0-alpha - 2026-12-18

### Security

- `VisibleDocuments`, which a provider implements: at each search, `Search::search()` asks it which of the documents
  found the person asking may still see, and leaves the others out of the page and of its total. A page turned
  private, or deleted, is no longer shown while the index is being updated.
- With `index_entities: outbox`, what must no longer be found leaves the index as soon as the flush commits, without
  waiting for the relay: the documents of an entity deleted, and those of an entity updated that its provider no longer
  gives (`Search::hiddenAt()`). The records still remove them once relayed; a flush inside a transaction still open
  leaves them to the relay.

### Added

- `SearchRequest::status()`: 404 for a results page whose address repeats a value, whose values chosen find nothing,
  or past its last page, as Google asks of faceted navigation; 200 otherwise.
- `Day`, a day in a person's time zone: its calendar date, `date()`, and the quarters of an hour in UTC it covers,
  `quarters()`, which find the instants a provider indexes with `Day::quarterOf()`.
- `SearchResult::keeping()`, the same page with some of its documents only.

### Changed

- The development requirements take `phil/ux-kit-bundle`, the new name of `phil/ux-kit`, which the suggestions name too.

## 0.4.0-alpha - 2026-12-11

### Security

- Requires Symfony UX 3.9 (`symfony/ux-twig-component`), for its hardening of the requests the components answer;
  earlier versions are no longer accepted.

### Added

- `InvalidSearch::because()` takes the exception that caused the refusal, a file or a lock that failed below an
  adapter, as its second argument.

- `loupe.lock`, a node as in phil/backup-bundle: `factory`, the service id of the Symfony Lock factory the writers of a
  Loupe index share, given to `LoupeIndex` as its third argument, and `ttl`, the seconds a lock lives at most in a store
  whose locks expire, one hour by default, given as its fifth: processes on several hosts that write to one directory
  name a factory whose store they share. Without a factory, the lock stays a flock file in the directory of each index.

### Changed

- The alias of the `main` branch is `0.4.x-dev`, the minor version these changes open, so that the packages that
  require 0.4 install beside the main branch.

- `adapter: loupe` gives `LoupeIndex` the `logger` service, when there is one, as its fourth argument: with
  `phil/search-loupe` 0.2, an old directory that cannot be deleted is a warning in the log.

- The development requirements accept `phil/outbox` 0.3, the minor version of its main branch and no earlier one, so
  that the package installs on its own beside that package.

## 0.3.0-alpha - 2026-11-25

A behaviour change in alpha, a minor bump — with Meilisearch or Loupe, the entities are
indexed through `phil/outbox-bundle` by default, which an application installs or replaces with `index_entities:
direct`.

### Added

- Indexing through the outbox, `index_entities: outbox`: `OutboxIndexingListener` records, in the transaction of the
  flush, each entity a provider knows that was inserted or updated, by its class and identifier, and each document of an
  entity deleted, by its index and identifier, the records of one entity under one ordering key; `SearchOutboxCodec`
  rebuilds them as `IndexEntity` and `RemoveDocument`, skipping a class no entity manager maps any more, and
  `OutboxIndexer` indexes the entity as it then is, or removes the document, when `phil/outbox-bundle` relays them. A
  flush rolled back records nothing; an engine down leaves the records to the relay, which tries again.

### Added

- `meilisearch.http_client`, `meilisearch.timeout` and `meilisearch.max_duration`: the HTTP client that calls
  Meilisearch, `http_client` by default, and how long a call may take, 5 and 10 seconds by default;
  `MeilisearchIndex::TIMEOUT` and `MAX_DURATION`, and its last two arguments, optional.

### Changed

- The development requirements accept `phil/ux-kit` 0.6, the minor version of its main branch and no earlier one, so
  that the package installs on its own beside that package.
- Requires the latest minor of each dependency (`doctrine/orm` 3.8, `doctrine/dbal` 4.6), and of each development
  requirement (`doctrine/doctrine-bundle` 3.4, `twig/twig` 3.31, `symfony/ux-twig-component` 3.8,
  `php-webdriver/webdriver` 1.16, …).
- `index_entities` is `outbox` by default with Meilisearch and Loupe, and needs `phil/outbox-bundle` on the connection
  of the entities; `direct`, the indexing after each flush, stays an option and the default with the table of the
  database; `none` indexes nothing. `true` is the default of the adapter, `false` is `none`. The bundle requires
  `doctrine/persistence`.
- The development requirements take `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on
  2026-11-24.

### Security

- An index outside the database no longer receives the documents of a flush its transaction rolls back, nor misses those
  of a flush committed while the engine was down: with `index_entities: outbox`, the default for Meilisearch and Loupe,
  the index follows the database through the outbox.

### Security

- `MeilisearchIndex` called Meilisearch without a timeout: a slow server held a worker until `default_socket_timeout`,
  60 seconds. Every call waits 5 seconds at most for a byte and lasts 10 at most by default.

## 0.2.0-alpha - 2026-11-18

The index and the identifier of a document compare byte by byte on MySQL and MariaDB.
See [Upgrading from 0.1](doc/installation.md#upgrading-from-01).

### Changed

- `SearchTable::configure()` takes the platform of the connection as its second argument, and the schema listener
  gives it: on MySQL and MariaDB, `index_name` and `document_id` of `phil_search_document` take the `utf8mb4`
  character set and the `utf8mb4_bin` collation. PostgreSQL and SQLite keep their default, which compares bytes
  already.

### Fixed

- Under the default case-insensitive collation of MySQL and MariaDB, indexing the document `post-a` replaced the
  document `Post-A` of the same index, and removing one removed the other.

## 0.1.0-alpha - 2026-11-12

### Added

- `Document`, `Index`, `SearchQuery`, `SearchResult`, `SearchException` and `InvalidSearch`; a filter that is a list
  of values, any of which a document may have; facets, counted per value in `SearchResult::$facets` as `FacetValue`,
  most first, each facet counted without its own filter; the language of a query, given or read from its filter
  `locale`; its terms and their alternatives; `Phrase`, how words are compared.
- Synonyms per language: `SynonymRule`, equivalent or one-way; the port `SynonymProvider`, tagged
  `phil_search.synonym_provider` by autoconfiguration; `SynonymExpander`, which reads the rules of a language once
  until the container is reset and gives each phrase of a query its alternatives, longest phrase first;
  `RejectedForms` and `RejectedFormSynonyms`, the forms a vocabulary rejects as one-way synonyms;
  `SynonymAwareIndex`, for an engine that keeps synonyms itself; `SynonymStoreProvider`, the store of
  `phil/search-synonyms`; `Search::publishSynonyms()`, also called after a rebuild; `SynonymsCommand`,
  `phil:search:synonyms`.
- The filters of a results page: `SearchRequest`, the words, the values chosen and the page read from a query string,
  and the query strings that remove a filter or all of them; the Twig component `PhilSearchFilters`, drawn with the
  recipes Badge, Button, Checkbox and Field of the PHIL UX kit, working as plain links and a plain form, its count of
  results in a live region; `KitComponents` and `KitSubdirectoryPass`; the translations `phil_search` in English and
  French; the Stimulus controller `filters`, which applies a box as it is ticked, follows the links in place, draws
  the filters and the results again without a reload, gives the focus back, says the count, and draws the previous
  filters on going back; its directory mapped for AssetMapper.
- `Search`, `SearchIndex` and `DocumentProvider`; `Search::index()`, which takes several resources and sends their
  documents in one call to the index; `Search::addressesOf()`, `Search::removeAt()` and `Search::forget()`; every
  index name checked before an adapter sees it; `SearchIndex::rebuild()`, which keeps the index searchable and leaves
  it as it was when the rebuild fails.
- `SearchActionSchema`: the site's search as a schema.org `WebSite` with its `SearchAction`.
- `DbalSearchIndex`, whose rebuild is one transaction, whose removal of several documents is one statement, whose
  search without words, filters or facets pages in SQL, which finds a term by any of its alternatives, a phrase across
  a line break, and counts facets on the rows it reads; `SearchTable`; `SearchSchemaListener`.
- `MeilisearchIndex`, which adds filterable attributes to those the index has and writes them only when they grow,
  quotes filter values as they are, filters on a list with `IN`, counts facets with its facet distribution — one more
  query per facet whose filter is set, sent together to `/multi-search` —, writes the synonyms of the index, and
  rebuilds into `{index}__rebuild` before swapping; `SearchFailed`.
- The adapter `loupe`, with the key `loupe.directory`: the `LoupeIndex` of `phil/search-loupe`, named and registered
  when that package is installed; `LOUPE_INDEX` and `LOUPE_FACTORY`.
- `PhilSearchBundle`, extension alias `phil_search`, keys `adapter`, `connection`, `meilisearch`, `loupe`,
  `index_entities`, `batch`, `synonyms` — `languages`, `directory`, `store`, `rejected_forms` — and
  `kit_subdirectory`.
- `IndexOnFlushListener`, which reads a deleted entity's place in the indexes before the flush, notes what a flush
  will do per entity manager, indexes the entities of a flush together and its removals one call per index, in the
  order of the changes, and forgets it when the flush fails, the entity manager is cleared or the container is reset.
- `ReindexCommand`.
- The benchmarks of the database index, with facets, and of the expander of synonyms.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
