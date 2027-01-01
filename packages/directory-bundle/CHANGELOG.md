# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/directory-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.5.0-alpha.

The two tables gain columns, and the claims have a
table of their own: see
[Upgrading from 0.4](doc/installation.md#upgrading-from-04).

### Added

- `ListingImporter` creates listings in a batch with the addresses, the author and the dates they had elsewhere. A key
  names each one, so that an import runs again without creating anything twice; one refused leaves the others.
- A listing says that what it lists is closed, since a day when that is known: `Directory::close()`, `reopen()`, and two
  fields on the page of its editors. The option `list_closed` of a genre leaves the closed ones out of its list.
- A genre has fields of its own (`fields`, with `phil/custom-fields-bundle`), categories its list is filtered by
  (`categories`, with `phil/taxonomy-bundle`) and opening hours (`opening_hours`, with `phil/opening-hours-bundle`).
  Without these options, nothing changes and none of these bundles is needed.
- `contact_details` of a genre: the page of a listing shows its postal address and how to reach it. It is `false` by
  default: the listings already published may hold details no page showed. The form says which it is.
- A listing goes online and offline at a set moment with `phil/scheduled-transitions-bundle`, proven on MySQL and
  PostgreSQL and documented, with the background task it needs.
- An administrator refuses a draft with a reason, `Directory::refuse()`, which its author and its editors read on the
  pages of the listing until the draft changes.
- A listing says since when it is up to date: its author and its editors confirm it with a button, and its page shows
  the date.
- `reports` of a genre: someone signed in reports a listing as out of date, with `phil/moderation-bundle`, whose
  moderators hide it and restore it without touching the choice of its author.
- `claims` of a genre: someone signed in says that a listing is theirs and what proves it; an administrator makes them an
  editor or the owner, or refuses with a reason. Before giving the listing to an owner, the administrator says whether
  its author stays an editor or no longer has access.
- `claim_proof_months`, 6 by default: how long the proof of a claim and the reason of a refusal stay after the answer, for
  the administrators to settle a disagreement. The command `phil:directory:purge-claims`, to run every night, then deletes
  them; the answer and its date remain.
- `contacts` of a genre: a listing has several contact cards, one per person or role, in the order its author chooses,
  each reserved unless it is made public. `phil/privacy-bundle` exports a card to its person and erases it from every
  version.
- `prices` of a genre, with `phil/money-bundle`: named prices, each an exact amount with its currency or free, and a
  note.
- `nearby` of a genre: its listings by distance. The browser sorts them from the visitor's position, which is never
  sent; with a geocoder, the server sorts them from a city.
- The events `DraftRefused`, `ListingClaimed` and `ClaimDecided`, for an application to tell people.
- `Listing::createdAt()`: when a listing was first written, kept from this version on.

### Fixed

- An address another listing already has is refused on the field of the address, in the reader's language, and by the
  history when a draft is published too late. The page showed an English message with an internal identifier at its top,
  and the publication answered with an error 403.
- The page of a listing taken offline is not found: it answered with an error 500.
- A listing its author made reachable only by its address is no longer found by the search of `phil/search-bundle`.
- `ListingVoter` says why it refuses, in the profiler and in the message of an access denied.
- A name or an address of more than 255 characters, and an editor's identifier of more than 255 bytes, are refused on
  their own field of the form, in the reader's language. The page showed the English message of the model at its top.
- Whoever writes a version under an identifier of more than 255 characters is refused with a message, before the
  database.
- A page number of the query string too large for an integer, `?page=99999999999999999999`, reads as the furthest page
  again: the Serializer of Symfony 8.2.3 refuses it, and the first page was shown.

### Changed

- The development requirements name `phil/custom-fields`, `phil/instant-messenger`, `phil/money`, `phil/opening-hours`,
  `phil/resource`, `phil/url` and `phil/ux-kit-bundle`, which the tests of the new options use.
- **A new listing is unlisted**: only those who have its address find it, until its author decides otherwise. A genre
  that lists businesses only keeps the former behavior with `listed: true`. The listings already written do not change.
- `ImportedListing::$indexing` is `null` by default, for what a new listing of its genre has: an import of pages that
  were public names `Indexing::Listed`.
- Declares `ext-ctype`, which reads the page number of the query string, and `ext-mbstring`, which counts the characters
  of what a person writes.
- Requires `symfony/translation-contracts`: the forms translate the errors they add.
- Accepts `phil/ddd-bundle` 0.7, the minor version its main branch opens, as well as 0.5 and 0.6.
- Requires `psr/clock`, `psr/event-dispatcher`, `symfony/console` and `symfony/workflow`.
- The export of `phil/privacy-bundle` says whether a listing is closed, and since when, whether it is
  hidden, when it was confirmed, why a version was refused, and the claims of the person. Its erasure deletes the
  claims.
- The constructor of `DirectoryRoutes` takes the five new words of the addresses, which `words` names: `refuse`,
  `confirm`, `claim`, `claims` and `nearby`.
- The constructor of `Directory` takes a `ContentPublisher` and a clock: an application that builds it by hand, rather
  than from the container, gives them.

### Security

- Requires `phil/content-bundle` 0.7.0-alpha, its latest security release; earlier versions are no longer accepted.

## 0.4.2-alpha - 2026-12-29

### Security

- Requires `phil/content-bundle` 0.6.0-alpha, its latest security release; earlier versions are no longer accepted.

- An access or erasure request of `phil/privacy-bundle` reaches the directory: only an application that called
  `Directory::eraseUser()` itself erased a user from it, and nothing exported what they wrote. When that bundle is
  installed, the module `directory` exports the listings a user wrote or edits and the versions they signed, and takes
  their identifier off them. Nothing to configure; calling `eraseUser()` as well does no harm.

### Changed

- The development requirements accept `phil/privacy-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.
- Accepts `phil/ddd-bundle` 0.6, the minor version its main branch opens, as well as 0.5.
- The development requirements name `phil/bench`, which runs the benchmarks.

## 0.4.1-alpha - 2026-12-22

### Security

- Requires `twig/twig` 3.32.1: the security release of Twig of 2026-12-21 fixes the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`, `CVE-2026-156285` and
  `CVE-2026-156286`.
- Requires `phil/address-bundle` 0.2.5-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/contact-bundle` 0.2.4-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/content-bundle` 0.5.1-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/geo-bundle` 0.3.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.4.0-alpha - 2026-12-18

### Changed

- Requires `phil/ddd` 0.1 and `phil/ddd-bundle` 0.5: the domain errors, identifiers and events of the bundle come
  from `Phil\Ddd\…` (`DomainError`, `InvalidValue`…) instead of `Phil\DddBundle\Domain\…`, with no alias. An
  application that catches them by their former names changes its `use`.
- Accepts `phil/sitemap` 0.2, the minor version its main branch opens, as well as 0.1.1.
- Accepts `phil/geo` 0.2, the minor version its main branch opens, as well as 0.1.2.
- Accepts `phil/geo-bundle` 0.3, the minor version its main branch opens, as well as 0.2.1.

### Security

- Requires `phil/address-bundle` 0.2.4-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/contact-bundle` 0.2.3-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/content-bundle` 0.5.0-alpha, its latest security release; earlier versions are no longer accepted.

## 0.3.4-alpha - 2026-12-16

### Changed

- Requires `phil/ddd-bundle` 0.4, the minor version published on 2026-12-15, and no earlier one.
- The development requirements take `phil/privacy-bundle` 0.6, the minor version published on 2026-12-11, and no earlier
  one.

### Security

- Requires `symfony/form`, `symfony/http-foundation`, `symfony/http-kernel`, `symfony/routing`, `symfony/security-core`
  and `symfony/serializer` 8.2.2: the security releases of Symfony of 2026-12-16 fix the advisories on the earlier
  versions, which are no longer accepted. The advisories fixed: `symfony/form` `CVE-2026-151734` and `CVE-2026-149616`;
  `symfony/http-foundation` `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`;
  `symfony/http-kernel` `CVE-2026-149617` (high), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and `CVE-2026-151743`; `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` and `CVE-2026-149621`; `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` and
  `CVE-2026-149627`; `symfony/serializer` `CVE-2026-149609` (high), `CVE-2026-149611` (high), `CVE-2026-149613` (high),
  `CVE-2026-149614` (high), `CVE-2026-151725` (high), `CVE-2026-149615` and `CVE-2026-149636`.
- Requires `phil/address-bundle` 0.2.3-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/contact-bundle` 0.2.2-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/content-bundle` 0.4.4-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/ddd-bundle` 0.4.1-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/geo-bundle` 0.2.1-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/contact` 0.1.3-alpha, its latest security release; earlier versions are no longer accepted.

## 0.3.3-alpha - 2026-12-11

### Changed

- Accepts `phil/geo-bundle` 0.2, the minor version its main branch opens, as well as 0.1.

## 0.3.2-alpha - 2026-12-08

### Security

- Requires `phil/address` 0.1.1-alpha, whose `DataImporter` no longer deletes the files a symbolic link points to;
  earlier versions are no longer accepted.
- Requires `phil/contact` 0.1.2-alpha, which no longer copies a refused email address into its messages, and checks it
  with `phil/email-address`; earlier versions are no longer accepted.
- Requires `phil/geo` 0.1.2-alpha, whose messages no longer name the IP address looked up; earlier versions are no
  longer accepted.
- Requires `phil/address-bundle` 0.2.2-alpha, which no longer accepts the versions of `phil/address` before its security
  fix; earlier versions are no longer accepted.
- Requires `phil/contact-bundle` 0.2.1-alpha, which no longer accepts the versions of `phil/contact` before its security
  fix; earlier versions are no longer accepted.
- Requires `phil/content-bundle` 0.4.1-alpha, which no longer accepts the versions of `phil/markup` before its security
  fix; earlier versions are no longer accepted.
- Requires `phil/geo-bundle` 0.1.5-alpha, which no longer accepts the versions of `phil/geo` before its security fix;
  earlier versions are no longer accepted.

### Changed

- `DirectoryRoutes` takes the identifier of a listing with `Requirement::UUID` of symfony/routing instead of its own
  expression, now removed: the pages that write a listing are routed only under a UUID of version 1 or 3 to 8 with its
  RFC 9562 variant, in lowercase, as `ListingId::generate()` draws it; any other value of the same shape, the nil UUID
  among them, is a 404 of the router rather than of the controller.

## 0.3.1-alpha - 2026-12-02

### Fixed

- `DoctrineUserErasure` flushes every 500 listings and versions it walks (`DoctrineUserErasure::BATCH`) and detaches
  those it loaded, instead of keeping the whole directory in the unit of work until one flush at the end. A listing or a
  version the caller loaded before `erase()` stays managed, and so does every entity of another class.

## 0.3.0-alpha - 2026-12-01

### Changed

- Requires `phil/address-bundle` 0.2, `phil/contact-bundle` 0.2 and `phil/ddd-bundle` 0.3, the minor versions published
  on 2026-12-01, and no earlier ones.
- `ListingId` uses the concrete `IdentifierType` of `phil/ddd-bundle`, registered under the name of its class:
  `ListingIdType` and the type name `phil_directory_listing_id` go, and the `id` column of a listing names no type.
  The bundle tags `ListingId` and runs the pass that registers it.
- Requires `symfony/serializer`, `symfony/property-access` and `symfony/property-info` 8.2: the pages read their query
  string with `#[MapQueryString]`, and need the Serializer of FrameworkBundle, on whenever `symfony/serializer` is
  installed.
- The list of a genre reads `?page=` into `PageQuery` with `#[MapQueryString]` and `skip_invalid_attributes`: a value
  that is not a whole number (`?page=abc`, `?page=0`, `?page=-3`) shows the first page instead of answering 404; a page
  above 999 999 999 reads as that bound, and a page past the last still answers 404.

### Security

- Requires `phil/contact` 0.1.1-alpha, which no longer accepts the vulnerable versions of its own dependencies; earlier
  versions are no longer accepted.
- Requires `phil/content-bundle` 0.4, the minor version published on 2026-12-01: 0.3.0-alpha, which signed preview links
  under the secret itself and accepted a vulnerable `twig/twig` until 0.3.1-alpha, is no longer accepted.
- Requires `phil/geo` 0.1.1-alpha, which puts a timeout on its HTTP adapters and no longer sends a private address to
  ipstack; earlier versions are no longer accepted.
- Requires `phil/geo-bundle` 0.1.3-alpha, which puts the timeouts of `phil_geo.http` on its geocoders and on ipstack,
  and no longer accepts the vulnerable versions of its own dependencies; earlier versions are no longer accepted.
- Requires `phil/sitemap` 0.1.1-alpha, which reads an address as a browser does, so that a user name no longer passes
  for the host; earlier versions are no longer accepted.

## 0.2.2-alpha - 2026-11-26

### Changed

- Accepts `phil/ddd-bundle` 0.2 as well as 0.1 (`^0.1@dev || ^0.2@dev`), so that it installs beside the typed
  identifiers in controllers and the Serializer.

## 0.2.1-alpha - 2026-11-25

### Changed

- Requires the latest minor of each dependency (`doctrine/orm` 3.8, `doctrine/dbal` 4.6, `twig/twig` 3.31,
  `phil/content-bundle` 0.3), and of each development requirement (`doctrine/doctrine-bundle` 3.4).

### Security

- Requires `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on 2026-11-24.

## 0.2.0-alpha - 2026-11-20

The genre and the author of a listing, and who wrote a version, compare byte by byte
on MySQL and MariaDB. See [Upgrading from 0.1](doc/installation.md#upgrading-from-01).

### Added

- `Infrastructure\Doctrine\BinaryKeysListener`, on the ORM's `loadClassMetadata` event after the mapping listener of
  content-bundle, its `FIELDS` and its `EDITED_BY_FIELDS`: the fields that compare byte by byte on MySQL and MariaDB,
  by entity and on every class that implements `EditedByCapable`.

### Changed

- On MySQL and MariaDB, `genre` and `author` of `phil_directory_listing`, and `edited_by` of
  `phil_directory_listing_dimension`, take the `utf8mb4` character set and the `utf8mb4_bin` collation in the schema
  the ORM generates, through `Infrastructure\Doctrine\BinaryKeysListener`.
  PostgreSQL and SQLite keep their default, which compares bytes already. The migration, which
  `doctrine:migrations:diff` writes:

  ```sql
  -- MySQL and MariaDB
  ALTER TABLE phil_directory_listing
      MODIFY genre VARCHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL,
      MODIFY author VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL;
  ALTER TABLE phil_directory_listing_dimension
      MODIFY edited_by VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL;
  -- PostgreSQL and SQLite: nothing to run.
  ```

  Apply it with `doctrine:migrations:migrate`, or run the statements by hand on MySQL and MariaDB; the duplicate check
  to run first is in the upgrade guide.

- `doctrine/dbal` is required, already required by `doctrine/orm`: `BinaryKeysListener` reads the platform of the
  connection.

### Security

- Under the default case-insensitive collation of MySQL and MariaDB, a query on `author` for the user `Ann` — an
  application's list of a user's listings — also matched the listings of `ann`, and a row written in the genre
  `Podcast` outside the bundle was listed under `podcast`. Erasing the user `Ann` also emptied `edited_by` on the
  versions `ann` wrote.

## 0.1.2-alpha - 2026-11-18

### Changed

- `phil/content-bundle` 0.3 is accepted beside 0.1 and 0.2.

## 0.1.1-alpha - 2026-11-17

### Changed

- `phil/content-bundle` 0.2 is accepted beside 0.1.

## 0.1.0-alpha - 2026-11-12

### Added

- The option `allow_localhost`, `false` by default: `true`, in development and tests, lets the pages of the sitemap be
  on `localhost` or under `.localhost`; `DirectoryUrlProvider` takes it as its last argument.
- `Listing` (table `phil_directory_listing`): a genre, an author and up to 50 editors; `ListingDimension` (table
  `phil_directory_listing_dimension`) with the content capabilities workflow, SEO, excerpt, routable and body.
- The capabilities contact, address, location and edited-by, with their mappings, data mappers, mergers and
  normalizers.
- `Directory`: `create()`, `edit()`, `publish()`, `addEditor()`, `removeEditor()`, `changeIndexing()`, `draft()`,
  `published()` (with an offset, a limit and the reader of phil/indexing-consent), `find()`, `history()`, which reads
  a locale's versions in one query; a change by an author or an editor waits for an administrator unless
  `publish_every_change` is on.
- Relations between genres, the key `relations`: `Relation`, `Relations` and `RelatedListings`; the capability
  related (`RelatedCapable`, `RelatedTrait`, `RelatedPipeline`, the JSON column `related`); `Directory::related()` and
  `relationsFrom()`, the related listings checked on `create()` and `edit()`; a choice per relation in `ListingType`,
  the option `relations`; the related listings on the page of a listing. The related listings a listing names are
  read by their identifiers, and so are those that name it, looked up first among the live rows of their genre
  through the port `RelatedLookup` and its Doctrine adapter `DoctrineRelatedLookup`.
- The list of a genre, the related listings and the sitemap read the published listings in a few queries, filtered
  on the genre column, through content-bundle's `PublishedRowQuery`. A listing published without a slug has no page,
  and is left out of them.
- Who finds a listing, as its author decides with phil/indexing-consent: `Listing` implements `HasIndexingConsent`,
  its choice kept in the columns `indexing` and `site_listed` and changed at once by its author or an administrator,
  from the page of its editors; the list of a genre and the related listings leave out an unlisted listing, the
  sitemap any listing that is not listed, in the same query; the page of a listing that is not listed sends
  `noindex, noarchive` in `X-Robots-Tag` and `<meta name="robots">`, and carries the choice under
  `IndexingPolicy::REQUEST_ATTRIBUTE` for the structured data of the page.
- `Directory::eraseUser()`, through the port `UserErasure` and its Doctrine adapter `DoctrineUserErasure`: an erased
  account's identifier leaves the listings it wrote or edits (`Listing::forget()`) and the `editedBy` of every version
  it wrote; the documentation says which identifiers are kept, for how long, and who sees them.
- `PhilDirectoryBundle`, extension alias `phil_directory` (`genres`, `admin_role`, `publish_every_change`,
  `sitemap_locale`, `words`, `page_size`, `relations`); it prepends the Doctrine mapping, the identifier type and the
  content root.
- `ListingVoter`: `phil_directory.edit`, `phil_directory.editors`, `phil_directory.publish`.
- `ListingType`, `EditorsType`, `DirectoryController` and the route loader `phil_directory`: the list, a listing, its
  form, its editors, its history and its publication, for each genre. The list of a genre shows a page of
  `page_size` listings (50 by default, 1 to 500), `?page=2`, with links to the previous and the next page.
- `DirectoryUrlProvider`: one sitemap section per genre, read in chunks of 500; a genre whose key ends in an
  underscore and digits, as `season_2`, is the section `season-2` (`Sitemap::sectionNamed()`).
- The templates under `@PhilDirectory`, the translations `phil_directory` in French and English.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
