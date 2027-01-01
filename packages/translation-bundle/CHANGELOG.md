# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/translation-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.4.1-alpha.

### Changed

- Accepts `phil/translation-memory` 0.4, the minor version its main branch opens, as well as 0.3: the prices, currencies and
  percentages that differ from the source are reported with the other checks.

### Fixed

- A translation whose origin is longer than 255 characters, which an imported TMX file may hold, is refused by an
  `InvalidRecord` before the database.

## 0.4.0-alpha - 2026-12-29

The [upgrade guide](UPGRADE.md) says what an application does about it.

### Added

- `Translations::translate()`, `suggest()` and `clear()` take a `ShownSegment` too, as `review()` does.
- `LockingSegmentRepository`: a store that holds a row while it is changed. `DoctrineSegmentRepository` is one. A store
  of your own that is not one works as before, and two decisions made at the same moment may both be accepted.

### Changed

- The table `phil_translation_segment` has a new column, `proposed`: generate and run a migration.
- Requires `phil/translation-memory` 0.3, whose matches lose score when their translation was not reviewed. With the
  store `memory`, a suggestion learnt from an unreviewed segment is shown 5 points lower; the Doctrine store does not
  keep the reliability of a unit yet, and its scores are unchanged.

### Fixed

- A proposal of the memory, of a machine or of a person, never accepted, was published as translated when its source
  changed and came back to its first text. It comes back as `suggested`.
- A decision is compared with the row as it is in the database, held until it is written. It was compared with what the
  request had read before: a text saved in between by someone else could be marked as reviewed unread, or lost.
- The pages have no inline style any more, which a strict content security policy refused: their look comes from
  `public/translation.css`, which `assets:install` publishes.
- The pages follow the dark theme of the reader, and a long address breaks instead of widening a page of 320 pixels.
- A wide table scrolls in its own frame, which the keyboard reaches, instead of widening the page.

## 0.3.0-alpha - 2026-12-26

The [upgrade guide](UPGRADE.md) says what an application does about it.

### Added

- Conflicts of an XLIFF import are settled on the screen: the report shows both texts of each, with an explicit choice,
  posted to the new route `phil_translation_resolve`. In code, `Translations::pending()` and `Translations::resolve()`,
  with the enum `ConflictChoice`.
- `Translations::review()` and `Translations::confirm()` take a `ShownSegment`, what the person read; when the source or
  the target stored is another, they throw `SegmentChanged` and change nothing.

### Changed

- The forms of the segments carry `shown_source` and `shown_target`, which "Review" and "Still right" require. An
  application that overrides `translate.html.twig` adds them.
- Accepts `phil/ujo` 0.4, the minor version its main branch opens, as well as 0.3.

### Fixed

- "Review" and "Still right" approved the target stored, whatever the screen showed: a text typed and not saved was lost
  and the older one marked as reviewed, and a target or a source someone else had changed was approved unread. They now
  answer `409`, approve nothing, and show the page again with the text typed.
- Importing an old XLIFF file put its targets back over the corrections made since the export, even reviewed ones, and
  the translation memory learnt them. The site's version now stays, the memory learns nothing, and the unit is a
  conflict.

### Security

- Requires `phil/translation-memory` 0.2.0-alpha, its latest security release, at least; earlier versions are no longer
  accepted.
- An uploaded XLIFF or TBX file of 10 MiB could hold millions of XML nodes, and take gigabytes of memory once its tree was
  built. The two import screens now refuse more than 1 000 000 nodes (`Translations::MAX_FILE_NODES`) with `422`, before
  the tree is built (audit P-89).

## 0.2.6-alpha - 2026-12-22

### Changed

- Requires `phil/ujo` 0.3, the minor version published on 2026-12-18, and no earlier one.

### Security

- Requires `twig/twig` 3.32.1: the security release of Twig of 2026-12-21 fixes the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`, `CVE-2026-156285` and
  `CVE-2026-156286`.

## 0.2.5-alpha - 2026-12-16

### Security

- Requires `symfony/http-foundation`, `symfony/http-kernel` and `symfony/routing` 8.2.2: the security releases of
  Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted. The advisories fixed:
  `symfony/http-foundation` `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`;
  `symfony/http-kernel` `CVE-2026-149617` (high), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and `CVE-2026-151743`; `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` and `CVE-2026-149621`.

## 0.2.4-alpha - 2026-12-15

### Security

- Refuses `easycorp/easyadmin-bundle` before 5.11.2 when it is installed: the security release of 2026-12-15 fixes the
  advisories on the versions up to 5.11.1, among them custom actions and nested forms that bypass
  `setEntityPermission()` or the `EA_ACCESS_ENTITY` voters, search, filters and sorting that read restricted fields, and
  uploaded files saved under an executable or HTML extension. The 22 advisories of 2026-12-15, all fixed in 5.11.2:
  `GHSA-6f79-wg5c-74vr` and `GHSA-cvr9-v475-4f6g` (high); `GHSA-3cr4-466w-9j8g`, `GHSA-3mpj-pg6f-9x92`,
  `GHSA-56hr-3hgv-4vhj`, `GHSA-5gf3-4xf8-c4gv`, `GHSA-7cqh-6xmc-mc82`, `GHSA-7jxc-c45j-363w`, `GHSA-8g6j-953x-4wh6`,
  `GHSA-8p36-cxcp-xg24`, `GHSA-f535-mffv-3hgr`, `GHSA-gv25-jrv5-cqj3`, `GHSA-hrrm-67rx-mcwv`, `GHSA-hv2m-4qpv-pj6g`,
  `GHSA-qgg8-6wx2-m7vw`, `GHSA-rh3m-7xvp-gfxc`, `GHSA-w7f5-c3qg-37r8`, `GHSA-wp2c-2c4w-fhmv` and `GHSA-xhhj-2rrf-xx5c`
  (moderate); `GHSA-2jh6-r7qp-8fg4`, `GHSA-3rf5-v82h-xgqv` and `GHSA-84qg-g3px-fp77` (low).

### Changed

- Accepts `phil/ujo` 0.2, the minor version its main branch opens, as well as 0.1.

## 0.2.3-alpha - 2026-12-11

### Security

- Refuses `easycorp/easyadmin-bundle` before 5.11 when it is installed, 5.11 escaping the formatted value of
  `ColorField` in its `title` attribute and bounding the page number of an index; the advisories fixed in 5.10.1 and
  5.10.2 (GHSA-c5xv-2j99-45jj, GHSA-79rr-99xc-qph7, GHSA-h56q-w6ch-5948, GHSA-mfxg-4563-r7p4, GHSA-h72x-jh3r-wmqj) stay
  excluded.

## 0.2.2-alpha - 2026-12-08

### Fixed

- The moments of the segments, the comments and the translation memory are stored in UTC (`datetime_utc_immutable`) and
  read back as the same instant: with `datetime_immutable` the wall time was kept and reread in the default timezone of
  PHP, so a moment taken in UTC came back hours off wherever that timezone is not UTC. The column stays a `DATETIME`;
  rows written before, by an application whose timezone is not UTC, hold its local time and are now read as UTC.

## 0.2.1-alpha - 2026-11-25

### Changed

- Requires the latest minor of each dependency (`doctrine/orm` 3.8, `doctrine/dbal` 4.6, `twig/twig` 3.31), and of
  each development requirement (`doctrine/doctrine-bundle` 3.4, `easycorp/easyadmin-bundle` 5.10).
- The development requirements take `easycorp/easyadmin-bundle` 5.10.4 or later, the release that fixes
  GHSA-f7rw-7wx5-3c54: a link to a route, like the menu links of this bundle, passed its `routeParams` to the controller
  of that route as arguments.

### Security

- Requires `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on 2026-11-24.
- Conflicts with `easycorp/easyadmin-bundle` below 5.10.4, the release that fixes GHSA-f7rw-7wx5-3c54: an application
  cannot install this bundle next to a vulnerable EasyAdmin, which stays optional.

## 0.2.0-alpha - 2026-11-18

The keys of the segments, memory, terms and comments compare byte by byte on MySQL and
MariaDB. See [Upgrading from 0.1](doc/storage.md#upgrading-from-01).

### Added

- `Infrastructure\Doctrine\BinaryKeysListener`, on the ORM's `loadClassMetadata` event, and its `FIELDS`: the fields of
  the bundle's entities that compare byte by byte on MySQL and MariaDB.

### Changed

- On MySQL and MariaDB, the keys of `phil_translation_segment`, `phil_translation_memory`, `phil_translation_term` and
  `phil_translation_comment` — documents, languages, segment keys, fingerprints, terms and the identifiers of the
  translators, reviewers and authors — take the `utf8mb4` character set and the `utf8mb4_bin` collation in the schema
  the ORM generates, through `Infrastructure\Doctrine\BinaryKeysListener`. PostgreSQL and SQLite keep their default,
  which compares bytes already.
- `doctrine/dbal` is required, already required by `doctrine/orm`: `BinaryKeysListener` reads the platform of the
  connection.

### Security

- Under the default case-insensitive collation of MySQL and MariaDB, the segment `Title` of a document was the segment
  `title`, the glossary could not hold `Apple` and `apple` as two terms, saving one replaced the other, and the work
  of the translator `Ann` was listed for `ann`.

## 0.1.0-alpha - 2026-11-12

### Added

- `Domain\Model\SegmentRecord`, `MemoryRecord` and `TermRecord`: the rows of the tables `phil_translation_segment`,
  `phil_translation_memory` and `phil_translation_term`, keyed by document, target language and segment key; by
  languages and source fingerprint; by languages and term. A segment row keeps who wrote and reviewed its target,
  whether a machine proposed it, and the flags of its quality checks; a term row keeps the inflected forms of the term
  and of its translations. `InvalidRecord` for a document reference, a term, a person or flags out of bounds, or a row
  given another segment or term.
- `Domain\Model\CommentRecord`: the comments on segments, in the table `phil_translation_comment`, 1 to 4000
  characters, signed by an identifier.
- `Domain\Repository\SegmentRepository`, `TermRepository` and `Contract\CommentRepository`, the ports of the stores.
- `Application\SourceDocuments`, `SourceDocument` and `TranslationPolicy` — who may translate, review and edit
  glossaries —, the application's ports behind the screen; `NotFound` for a segment, a document, a term or a comment
  the stores do not hold.
- `Application\Contract\Translators`: the identifier of the current user and the public credit of each translator.
- `Application\Contract\MachineTranslator` and `MachineTranslationFailed`: machine translation behind adapters named
  after their service, off by default.
- `Application\Translations`: a document prepared — cut, synchronized, new segments proposed the exact matches of the
  memory —, or its preparation previewed and exported as XLIFF without storing anything; a segment translated, proposed,
  reviewed, confirmed or cleared, each signed by the current user, usable targets learnt by the memory; matches,
  glossary terms and issues of a segment; the quality checks of a segment, dismissed by flags kept with its row;
  progress; XLIFF export and import; machine translations proposed by batches of 50 and marked as machine output; the
  public credit of a document's translators; the translated document, read through the chain of a regional variant —
  `fr-CA`, `fr`, the source —, and its raw reading from the language's own segments.
- `Translations::import()` merges a unit marked `final` or `signed-off` as reviewed only with `canReview: true`, which
  the screen passes from `TranslationPolicy::canReview()`; by default, it merges it as translated.
- With a `TranslationPolicy`, the memory proposes and prefills only the units learnt from a document the current user
  may translate, or from no document.
- The screen answers a failure of the machine translator with a message of its own, never what the service answered.
- `Application\Glossaries`: terms put and removed, the glossary of a pair of languages with the forms of an inflector,
  TBX export and import.
- `Application\Comments` and `Credit`: comments added, listed by segment and removed; a person thanked and their
  counts.
- `Application\Progress`: the segments of a document counted by state, the usable share.
- Doctrine stores of segments, terms and memory — the memory looked up by fingerprint and by length —, and stores in
  memory.
- The configuration `phil_translation`: store, entity manager, granularity, prefill, minimum score, number of
  suggestions, the application's services, the layout, the regional variants, the translators, the inflector and
  machine translation; the Doctrine mapping of the rows, the screen's CSRF token
  among the stateless ones of FrameworkBundle and its Stimulus controller for AssetMapper prepended;
  `CsrfProtectionPass`, which stops the container with a message when `framework.csrf_protection` is false.
- `Infrastructure\Http\TranslationController` and its routes: the page of a document in a target language, a form per
  segment, XLIFF export and import with a report; the page and the export, `GET` requests, store nothing; forms from
  another site refused by `SameOriginGuard`, on the request's origin and Symfony's stateless CSRF check of the token
  `phil_translation`; the Twig templates `@PhilTranslation/translate.html.twig` and a layout of their own. The page shows
  the quality checks with a button that dismisses each, the target a regional variant inherits, the mark of machine
  output and the comments of each segment; routes to comment and to ask for machine translations.
- `Infrastructure\Http\GlossaryController` and its routes: the glossary of a pair of languages edited on screen
  through `Glossaries`, exported and imported as TBX; `@PhilTranslation/glossary.html.twig`.
- `Infrastructure\Twig\CreditsExtension` and `@PhilTranslation/credits.html.twig`: the Twig function
  `phil_translation_credits()` and the public credit of a document's translators.
- `Infrastructure\EasyAdmin\TranslationAdmin`: the menu links of an EasyAdmin back office to the glossary pages.
- The `csrf` Stimulus controller: a new CSRF token in each form of the screen as it is sent, in its field and in a
  cookie; the module of the double-submitted token and its tests under Node's test runner.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
