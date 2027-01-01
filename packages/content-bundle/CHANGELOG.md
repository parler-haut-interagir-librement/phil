# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/content-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.7.0-alpha.

Two tables change, `phil_content_route` and `phil_content_single_root`, to migrate before
the new code serves requests ([doc/storage.md](doc/storage.md#upgrading-from-06)).

### Added

- `phil_content.sitemap`, `true` by default: at `false`, the contents no longer give `phil/sitemap-bundle` their pages,
  for an application whose own `UrlProvider` does.
- `preview.previous_secrets`: the preview links signed under a former secret still open until they expire; new links
  are signed with `preview.secret` alone. After a leak, do not list the leaked secret.

### Changed

- Accepts `phil/ddd-bundle` 0.7, the minor version its main branch opens, as well as 0.5 and 0.6.
- `RouteUpdater`, `DoctrineRouteRepository` and `DoctrineSingleRootRepository` take a `ContentTenant`; a test that
  builds them passes `new SharedByAll()`.
- The identifier of a search document of a tenant-scoped kind starts with a digest of its tenant. An application that
  read the content from it takes the filter `reference`.
- The development requirements accept `phil/tenancy-bundle` 0.5, the minor version its main branch opens, as well as
  0.4.
- The development requirements accept `phil/audit-bundle` 0.5, the minor version its main branch opens, as well as
  0.4.

### Fixed

- An application with a bundle of its own named `PhilMarkupBundle` compiles again: the default compiler and purifier are
  left out only when their services exist, no longer when a bundle has the name of `phil/markup-bundle`'s.
- An old slug found in a fallback locale redirects to its own content only: in the requested locale when the address
  leads there, in the locale of the address otherwise. It could lead to another content, or to a page not found.
- The permanent redirect of an old slug is revalidated (`Cache-Control: no-cache`): a slug put back no longer loops in
  a browser that kept the redirect.
- A row whose body source holds only whitespace, written outside the bundle, reads as a row without a body. It failed
  its page, and the lists and the sitemap with it.
- A moment typed in the hour that repeats when the clocks go back is its first passage, in every time zone. In Paris
  or London, the publication left an hour late.
- A content whose canonical address is on another host is left out of the sitemap, and of the alternates of its
  translations.
- Saving the editing page writes the fields that were changed only. A value shared by the locales is no longer copied
  onto the locale, nor a flag nobody set written as `false`.
- The publication date and the date of a working copy are read back in UTC, whatever the time zone of PHP. An
  application that worked around the difference removes its correction.

### Security

- The addresses and the single contents of a kind whose root is `#[TenantScoped]` belong to their tenant. A tenant
  could take the address of another's page, which then answered 404. Run the migration, then
  `phil:content:tenancy:assign`.
- The documents of a tenant-scoped kind name their tenant, and a search shows those of the active tenant only. Rebuild
  the index with `phil:search:reindex`.

## 0.6.0-alpha - 2026-12-29

A new table, `phil_content_approved_draft`, to migrate before the new code serves requests
([doc/storage.md](doc/storage.md#upgrading-from-052)).

### Added

- With `phil/privacy-bundle`, an author's autosaves and named drafts are in the export of their data. The erasure deletes
  the autosaves and takes the author's name off the named drafts, which stay with the content. Without that bundle,
  `Application\Editing\AuthorPrivacy` does the same from PHP.

### Changed

- Accepts `phil/ddd-bundle` 0.6, the minor version its main branch opens, as well as 0.5.
- « Publish » in the administration saves and publishes in one transaction: a refused publication no longer saves the
  draft; the page still keeps what was typed.
- The persistence ports gain a method each: `ContentRootRepository::lock()` and `DimensionContentRepository::refresh()`.
  An application that implements them adds it.
- The event `VersionErased` has one more value, `copies`, before `erasedBy`; `phil/audit-bundle`'s trail records it.
- The port `WorkingCopyRepository` gains `findAllBy()`: an application that implements it adds it.
- `PublicationSchedule::schedule()` throws `ContentNotFound` for the publication of a content that does not exist.
- The development requirements name `phil/highlight-bundle` and `phil/ujo-bundle`, which the tests use.

### Fixed

- A draft that is too long, too complex or in an unknown format gets a clear refusal in the administration instead of an
  error 500.
- With `phil/markup-bundle`, contents are published by its compiler, with the formats it adds, whatever the order of the
  bundles. Without it, published text goes through the application's `HtmlRenderer`, so highlighting and typography apply.

### Security

- Two people editing the same draft no longer erase each other's work in silence. The second one is refused, keeps what
  they typed and sees what the draft says now; a name or a phone number the first one removed no longer comes back. From
  PHP, `ContentManager::draftRevision()` gives the revision that `edit()`, `editAndPublish()`, `publish()` and
  `removeDraft()` take. An application that replaced the editing template adds the hidden field `revision`.
- Someone who may save a draft, and not publish it, no longer changes what a scheduled publication puts online: the
  publication holds the draft it was scheduled with, and a draft changed since stays a draft. The editing page says so,
  and scheduling again approves the draft as it is then. **Schedule again the publications planned before the upgrade**:
  they have no approved draft. A `publish` planned through the `Scheduler` itself still puts the latest draft online.
- Erasing a version (`VersionErasure`) also erases every autosave and named draft of the content, which could repeat what
  had to go. **Erase again the versions erased before the upgrade**: the call now removes the copies left behind.

## 0.5.2-alpha - 2026-12-26

### Changed

- The development requirements take `phil/search-bundle` 0.6, the minor version released with it, and no earlier one.
- Accepts `phil/ujo` 0.4, the minor version its main branch opens, as well as 0.3.
- The development requirements name `phil/bench`, which runs the benchmarks.

### Security

- Refuses `phil/audit-bundle` before 0.4.2-alpha, its latest security release, when installed; earlier versions are no
  longer accepted.
- Requires `phil/markup` 0.6.0-alpha, its latest security release; earlier versions are no longer accepted.
- Refuses `phil/tenancy-bundle` before 0.4.0-alpha, its latest security release, when installed; earlier versions are no
  longer accepted.

## 0.5.1-alpha - 2026-12-22

### Changed

- The development requirements take `phil/audit-bundle` 0.4, `phil/search-bundle` 0.5 and `phil/tenancy-bundle` 0.3, the
  minor versions published on 2026-12-18, and no earlier ones.
- The development requirements take `phil/scheduled-transitions-bundle` 0.3, the minor version released with it, and no
  earlier one.
- A test holds the list of the contents to its number of queries, three per item at most. The development requirements
  take `phil/dev-tools`, whose `QueryBudget` counts them.

### Security

- Requires `twig/twig` 3.32.1: the security release of Twig of 2026-12-21 fixes the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`, `CVE-2026-156285` and
  `CVE-2026-156286`.

## 0.5.0-alpha - 2026-12-18

### Added

- `VersionErasure::erase()` erases one older version of a content, to answer a request under Law 25 or the GDPR: its
  draft rows are removed, so that neither the archive's history nor a comparison reads them again. The latest version
  and a version a locale is live from are refused. The `VersionErased` event carries identifiers only.
- `ContentArchive::compare()`: the normalized fields that differ from one publication to another.
- With `phil/audit-bundle` in the kernel, `AuditVersionErasures` writes each erased version to the trail, without what
  was erased, in the segment `audit_segment` names (`content` by default).

### Changed

- Requires `phil/ddd` 0.1 and `phil/ddd-bundle` 0.5: the domain errors, identifiers and events of the bundle come
  from `Phil\Ddd\…` (`DomainError`, `InvalidValue`…) instead of `Phil\DddBundle\Domain\…`, with no alias. An
  application that catches them by their former names changes its `use`.
- Accepts `phil/sitemap` 0.2, the minor version its main branch opens, as well as 0.1.1.
- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.1.6 and 0.2.

### Security

- Rights per kind of content: `phil_content.permissions` gives each kind's `view`, `create`, `save`, `delete`,
  `publish`, `history` and `others` to a role, `admin.role` by default, and `ContentVoter` decides them as the
  attributes of `ContentPermission` on a `ContentReference` or a resource key. Every page and action of the
  administration asks its right, and shows no button nor link it would refuse; on a content that is not the user's own
  (`ContentOwners`, implemented by the application), `others` is asked as well. The administration also deletes a
  content, behind `delete`.
- The administration shows the history of a content in a locale and compares two of its publications, for every kind,
  only to the holders of `history`: before, a version that was replaced was only readable through the public archive
  of `phil_content.archives`, and an application that showed the editors' history had no right to ask (the lesson of
  Wagtail's CVE-2026-44197, whose comparison view was open to whoever could not edit).
- `BodyDataMapper` refuses a body over a budget of the compiler — its bytes, the cells of its tables, the bytes its
  variables expand to — by `InvalidContent`, as it refuses a source that is not valid. `InputTooLarge` and
  `InputTooComplex` went past it and failed the request with a server error.
- Refuses `symfony/security-core` before 8.2.2 when installed: the package runs it when the application has it, and the
  security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted.
  The advisories fixed: `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` and `CVE-2026-149627`.
- Requires `phil/markup` 0.5.0-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/ujo` 0.3.0-alpha, its latest security release; earlier versions are no longer accepted.

## 0.4.4-alpha - 2026-12-16

### Security

- Requires `symfony/http-foundation`, `symfony/http-kernel`, `symfony/routing` and `symfony/workflow` 8.2.2: the
  security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted.
  The advisories fixed: `symfony/http-foundation` `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726`
  (high), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`;
  `symfony/http-kernel` `CVE-2026-149617` (high), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and `CVE-2026-151743`; `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` and `CVE-2026-149621`; `symfony/workflow` `CVE-2026-151742`.
- Requires `phil/ddd-bundle` 0.4.1-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/markup` 0.4.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.4.3-alpha - 2026-12-15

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

- Accepts `phil/markup` 0.4, the minor version its main branch opens, as well as 0.3.2.
- Accepts `phil/ujo` 0.2, the minor version its main branch opens, as well as 0.1.2.
- Accepts `phil/url` 0.2, the minor version its main branch opens, as well as 0.1.6.
- Accepts `phil/ddd-bundle` 0.4, the minor version its main branch opens, as well as 0.3.

## 0.4.2-alpha - 2026-12-11

### Security

- Refuses `easycorp/easyadmin-bundle` before 5.11 when it is installed, 5.11 escaping the formatted value of
  `ColorField` in its `title` attribute and bounding the page number of an index; the advisories fixed in 5.10.1 and
  5.10.2 (GHSA-c5xv-2j99-45jj, GHSA-79rr-99xc-qph7, GHSA-h56q-w6ch-5948, GHSA-mfxg-4563-r7p4, GHSA-h72x-jh3r-wmqj) stay
  excluded.

## 0.4.1-alpha - 2026-12-08

### Security

- Requires `phil/markup` 0.3.2-alpha, which bounds the size of the tables it renders; earlier versions are no longer
  accepted.

### Changed

- Requires `phil/url` 0.1.6-alpha, released beside this version; earlier versions are no longer accepted.

## 0.4.0-alpha - 2026-12-01

### Changed

- Requires `phil/ddd-bundle` 0.3, the minor version published on 2026-12-01, and no earlier one.
- The identifiers `DimensionContentId`, `RouteId` and `WorkingCopyId` use the concrete `IdentifierType` of
  `phil/ddd-bundle`, registered under the name of their class: `DimensionContentIdType`, `RouteIdType` and
  `WorkingCopyIdType` go, with the type names `phil_content_dimension_content_id`, `phil_content_route_id` and
  `phil_content_working_copy_id`. The bundle tags its identifiers and runs the pass that registers them, with or
  without `PhilDddBundle`.
- The columns of the identifiers, the locales and the versions name no type: a `Locale` or `Version` property maps to
  `phil_content_locale` or `phil_content_version` through the shared typed field mapper. The stage, a backed enum the
  ORM maps first, keeps `phil_content_stage`.
- The workflows `phil_content` and `phil_content_publication` no longer dispatch `workflow.announce`, which asked every
  guard of the transitions enabled after each transition, the application's included, with no one listening.
  `phil_content.workflow_announce: true` dispatches it again; every other event of `symfony/workflow` is dispatched as
  before. `ContentWorkflow::create()` and `PublicationWorkflow::create()` take the flag after the dispatcher, and
  `ContentWorkflow::eventsToDispatch()` gives the events argument of both.
- The development requirements accept `phil/search-bundle` 0.3, the minor version of its main branch and no earlier one,
  so that the package installs on its own beside that bundle.

### Security

- Requires `phil/publishing` 0.1.1-alpha, which no longer accepts the vulnerable versions of its own dependencies;
  earlier versions are no longer accepted.
- Requires `phil/sitemap` 0.1.1-alpha, which reads an address as a browser does, so that a user name no longer passes
  for the host; earlier versions are no longer accepted.
- Requires `phil/url` 0.1.2-alpha, which reads a path as a browser opens it, so that `..` and its encodings no longer
  get past an allowed prefix; earlier versions are no longer accepted.

## 0.3.2-alpha - 2026-11-26

### Changed

- Accepts `phil/ddd-bundle` 0.2 as well as 0.1 (`^0.1@dev || ^0.2@dev`), so that it installs beside the typed identifiers in
  controllers and the Serializer.

## 0.3.1-alpha - 2026-11-25

### Changed

- Requires the latest minor of each dependency (`doctrine/orm` 3.8, `doctrine/dbal` 4.6, `twig/twig` 3.31,
  `phil/markup` 0.3, …), and of each development requirement (`doctrine/doctrine-bundle` 3.4,
  `easycorp/easyadmin-bundle` 5.10). The identifiers of the roots are converted through the type provider of the
  connection, as DBAL 4.6 asks, instead of the static `Type::getType()`. The unique constraint the listener looks for
  is read as the index shape of `doctrine/orm` 3.8.
- The development requirements take `easycorp/easyadmin-bundle` 5.10.4 or later, the release that fixes
  GHSA-f7rw-7wx5-3c54: a link to a route, like the menu links of this bundle, passed its `routeParams` to the controller
  of that route as arguments.

### Security

- Requires `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on 2026-11-24.
- The signatures of the preview links were the HMAC under the secret itself, `%kernel.secret%` by default, which
  other bundles keyed their own hashes with. `PreviewLinks` derives its key by HKDF-SHA256 under
  `phil_content.preview_link` (`PreviewLinks::USAGE`). A preview link sent before the update stops working: send it
  again.
- Conflicts with `easycorp/easyadmin-bundle` below 5.10.4, the release that fixes GHSA-f7rw-7wx5-3c54: an application
  cannot install this bundle next to a vulnerable EasyAdmin, which stays optional.

## 0.3.0-alpha - 2026-11-18

The keys of the routes, single roots, working copies and rows compare byte by byte on
MySQL and MariaDB. See [Upgrading from 0.2](doc/storage.md#upgrading-from-02).

### Added

- `Infrastructure\Doctrine\BinaryKeysListener`, on the ORM's `loadClassMetadata` event, its `FIELDS`, the fields of
  the bundle's entities, and its `DIMENSION_FIELDS`, the fields of every subclass of `AbstractDimensionContent`, that
  compare byte by byte on MySQL and MariaDB.

### Changed

- `phil/markup` 0.3 is accepted beside 0.2.1.
- On MySQL and MariaDB, `resource_key`, `resource_id`, `slug` and `locale` of `phil_content_route`, `resource_key` and
  `resource_id` of `phil_content_single_root`, `resource_key`, `resource_id`, `locale` and `author` of
  `phil_content_working_copy`, and `locale`, `locale_key` and `stage` of the table of each row class take the `utf8mb4`
  character set and the `utf8mb4_bin` collation in the schema the ORM generates, through
  `Infrastructure\Doctrine\BinaryKeysListener`. PostgreSQL and SQLite keep their default, which compares bytes already.
- `phil/scheduled-transitions-bundle` 0.2 is accepted beside 0.1.

### Security

- Under the default case-insensitive collation of MySQL and MariaDB, the routes of the content `news:Doc-A` were found
  for `news:doc-a`, releasing the single root of one identifier freed the kind held under another case, and the
  autosave of the author `Ann` was given to `ann`.

## 0.2.0-alpha - 2026-11-17

A new table, `phil_content_single_root`, to migrate, and preview links signed over
their tenant or host, which refuses the links made before. See [Upgrading from 0.1](doc/storage.md#upgrading-from-01)
and the [preview links](doc/sitemap-feeds-previews.md#upgrading-from-01).

### Added

- `SingleRoot`, the entity of `phil_content_single_root`, whose primary key over the resource key refuses a second
  root of a single kind; the port `Domain\Contract\SingleRootRepository` and its adapter
  `DoctrineSingleRootRepository`; `InvalidContent::singleKindTaken()`.
- `Application\Exception\WriteConflict`, raised by `ContentTransaction::flush()` when a unique key it writes was
  taken by another transaction meanwhile, and `SlugTaken::meanwhile()`.
- `PreviewLinks::VERSION`, the version written before each signature.

### Changed

- `ContentManager::create()` records the root of a single kind in the transaction that creates it, and
  `ContentManager::delete()` frees the kind with its root; `ContentManager` takes the `SingleRootRepository` as its
  last, optional argument.
- A preview link is signed over its scope too — the active tenant of `phil/tenancy-bundle` when there is one, its host
  otherwise — and its signature starts with `v2.`: a link opened in another tenant or on another host is a `404`, and
  so are the links made by 0.1. `PreviewLinks` takes the `TenantContext` as its last, optional argument, and
  `PreviewLinks::verify()` the host the link was opened on as its last argument. `phil/tenancy-bundle` is suggested.
- `ContentPublisher` flushes the route of a publication apart from its rows.
- `phil/markup` 0.2.1 and `phil/ujo` 0.1.2 are required: bold and italic written in Markdown and the wikis reach the
  published HTML as `<strong>` and `<em>`, and the items of a checklist as disabled checkboxes in their labels.

### Fixed

- Two creations of one single kind at once no longer both create a root: the second is refused with `InvalidContent`,
  as a creation that finds the root already there.
- Two publications that take one slug in one locale at once end in `SlugTaken` for the second, instead of an
  exception of the database; the administration shows it as it shows a slug found taken.
- A preview link replayed on another tenant's host, with a shared secret, no longer shows that tenant's draft of the
  content of the same name.

## 0.1.1-alpha - 2026-11-14

### Fixed

- Publishing an HTML body keeps `<strong>` and `<em>` in its UJO and in the HTML compiled from it, apart from `<b>`
  and `<i>`, instead of turning them into `<b>` and `<i>`; publishing that UJO or that HTML again gives the same
  document. Brought by `phil/ujo` and `phil/markup`.

### Changed

- Requires `phil/ujo` `^0.1.1` and `phil/markup` `^0.2`, the versions that keep `<strong>` and `<em>`.

## 0.1.0-alpha - 2026-11-12

### Added

- Dimensions: a content root and its rows by locale, stage and version, the shared row, fallback chains and
  aggregation; the locale, the version and the chains are those of `phil/locale-dimensions`, and
  `DimensionLocales` raises their refusals as `InvalidDimension`.
- Capabilities: template, workflow, SEO, excerpt, link, slug and purified body, each with its data mapper (none for
  the workflow), merger, normalizer and mapping. A link to another site and a canonical URL are `Phil\Url\Url`, from
  `phil/url`, normalised; a slug is `Phil\Slug\Slug`, from `phil/slug`; a submitted value that is neither is an
  `InvalidContent`.
- The body's markup is `phil/markup`'s: the name of a format, a value of `MarkupFormat` — `markdown`, `html`, `bbcode`,
  `mediawiki`, `dokuwiki`, `creole`, `text` and `ujo` — or a format an add-on brings, the ports `MarkupCompiler` and
  `HtmlPurifier` (purifying at `Level::All`), and their adapters `DefaultCompiler` and `SanitizerPurifier`. A draft
  keeps the format its author writes in; a format the compiler does not know, and a UJO source that is not a valid
  document, are refused with `InvalidContent`.
- PHP interface for migrations (`ContentManager`), deletion of a root.
- Versions: freezing on publication, fork to the next version, latest version.
- Publication draft → live on `symfony/workflow`, the workflow `phil_content_publication`: `Publication`, a content
  in one locale; `PublicationWorkflow`; `PublicationMarkingStore`, which reads the draft row's place and publishes or
  takes offline through `ContentManager`; the service `phil_content.publication_workflow`, added to
  `workflow.registry` by `PublicationWorkflowPass` when the container has it. The publication date comes from the
  required `ClockInterface`, the container's `clock` service. Tested over in-memory ports with several locales, and
  in a kernel on SQLite, MySQL 8 and PostgreSQL.
- The body's lifecycle: publishing stores on the live row the draft's body converted into UJO — the UJO as its source,
  the format `ujo`, the HTML compiled from it and purified —, through the port `Application\Publication\BodyConverter`
  and its adapter `UjoBodyConverter` (`phil/markup`'s readers at `Level::Forum`, `phil/ujo`'s encoder). What the
  conversion does not keep, through the port `Application\Contract\ConversionLosses` and its `ConversionLoss` values,
  which `UjoBodyConverter` implements for a format of `phil/markup` or the name of a format an add-on brings, refuses
  the publication with `Application\Exception\PublicationLosesContent`, which lists the losses, until the editor
  accepts them: `ContentManager::publish(..., acceptLosses: true)`, `phil:content:publish --accept-losses` or a yes to
  its question in a terminal, the context `accept_losses` of the `phil_content_publication` workflow, or the box of the
  administration. The UJO's `time` is the moment of the
  publication, in milliseconds, from the clock. Raw HTML is published as text, a `raw` block of UJO included, unless
  `raw_html_role` names a trusted role (off by default), checked by Symfony's authorization checker (`RawHtmlRole`,
  with the optional `symfony/security-core`, behind the port `Application\Contract\RawHtmlPermission`) **on the
  author of each revision, never on the publisher**: the body records whether the editor who wrote its source held
  the role (`Body::$rawHtml`, the column `body_raw_html`, `bodyRawHtml` in the normalized form), a save that leaves the
  source and the format unchanged keeps that author, and a working copy keeps the role of the editor who saved it,
  whoever applies it (`Editing\AuthorRawHtml`, wired by `Infrastructure\Markup\RawHtmlAuthorPass`, the column
  `raw_html` of `phil_content_working_copy`). The raw HTML of an author who held the role is published as `raw`
  blocks, kept as `phil/ujo`'s `raw` profile allows, by any editor, and the draft, which its preview shows, renders it
  the same way (`BodyDataMapper` compiles it for `Level::All`); the raw HTML of any other author is published as text,
  even by a publisher who holds the role. The conversion runs before the
  publication changes anything; the columns are unchanged. Removing a draft puts back the frozen draft rows of the
  published version, localized and shared, so the author's text returns in its own format; a frozen row that no longer
  exists is replaced by its live twin.
- The events of `phil/publishing`: `ContentManager` dispatches `PagePublished` after a publication, and `PageRetired`
  after a locale is taken offline or for each live locale of a deleted root, through `Application\Publication\PageEvents`
  — the SEO canonical URL or else the absolute URL of the current route, the BCP 47 tag of the locale, « indexable »
  unless `noindex`, the content reference as owner identifier —, read from the live row and sent once the transaction
  returned; the port `Application\Contract\CanonicalAddresses` and its adapter `ContentCanonicalAddresses` over the
  router, `localhost` accepted in the kernel's debug mode only.
- Scheduled publication: the port `Application\Contract\PublicationSchedule` (`schedule`, `cancel`, `pending`) and
  `ScheduledPublication`; with `phil/scheduled-transitions-bundle`, its adapter `ScheduledTransitionsPublicationSchedule`
  over that bundle's `Scheduler`, `PublicationReferences` (`news:42@fr`) and `PublicationSubjects`, the resolver its
  workflow handler finds the publications by.
- The dated archive of the kinds under `phil_content.archives` — a « now » page —: `ContentArchive` (`history()`,
  `read()`) and `ArchivedVersion`, read from the frozen draft rows; `ArchiveController`, which serves one version with
  the content's template; the Twig function `content_archive`.
- Single kinds, `phil_content.singles` and `SingleKinds`: a second root refused, `ContentManager::single()` and the
  Twig function `content_single`.
- Working copies: `Domain\Draft\WorkingCopy` (table `phil_content_working_copy`, DBAL type
  `phil_content_working_copy_id`), the private autosave of each author and the named drafts of a content, 256 KiB of
  JSON at most; the port `Domain\Contract\WorkingCopyRepository` and its adapter `DoctrineWorkingCopyRepository`;
  `Application\Editing\WorkingCopies`, which applies them through `ContentManager::edit()`; `ContentManager::delete()`
  removes them.
- The administration (`phil_content.admin`): `ContentAdminController` — the list of contents by kind, creation, the
  editing page that saves, publishes, takes offline, discards, schedules, keeps and applies named drafts and restores
  the author's autosave, every form with its CSRF token —, its routes in `config/routes_admin.php`, its templates and
  its labels in the `phil_content` domain in English and French; `ContentAdmin::menuItems()` for an EasyAdmin
  dashboard; the Stimulus controller `phil--content-bundle--autosave`.
- The search feed of `phil/search-bundle`: `ContentDocumentProvider`, one document per live localized row — title, the
  UJO passage of the row's language as `body` and the others as `body_<language>`, the filters `kind`, `locale` and
  `reference` —, `noindex` left out; the key `phil_content.search_index`, `content` by default
  (`PhilContentBundle::SEARCH_INDEX`), read without loading the provider when the search bundle is not installed.
- `ContentManager::servedLocale()` and `exists()`.
- `PublishedContents` and `PublishedContent`: what a locale publishes, the latest first, read a page at a time in a
  few queries whatever their number (`find(PublishedRowQuery)`, `chunks()`, `latest(..., $withSlug)`), and the draft
  of a content.
- The port `PublishedRowRepository`, with `PublishedRowQuery` (filters on the root's fields and identifiers, rows
  with a slug, offset and limit), `PublishedOrder` (`Root`, `LatestPublished`, `Slug`) and `PublishedRow`; its
  Doctrine adapter `DoctrinePublishedRowRepository`, two queries per page; `RootIdentifiers`, shared with
  `DoctrineContentRootRepository`; `ContentAggregator::mergeRows()`, which merges rows already loaded;
  `DimensionContentRepository::findVersions()`, the rows of one locale in a stage, latest first.
- Doctrine storage: base classes, mapping listener, DBAL types, repositories and transaction, tested on SQLite,
  MySQL 8 and PostgreSQL.
- Route table, slug history and 301 redirects, resolver, tested on SQLite, MySQL 8 and PostgreSQL;
  `RouteRepository::findCurrentAmong()`, the current routes of many contents of one kind in one lookup.
- Controller and Twig rendering (template by key, content, SEO tags, URLs), tested in a kernel;
  `ContentUrlGenerator::generateAll()`, the URLs of many contents in one lookup of routes.
- `ContentSchema` and the Twig function `content_schema`: a normalized content as a schema.org `WebPage`,
  `Article` or the type a template asks for.
- The sitemap through `phil/sitemap-bundle`: `ContentUrlProvider`, a `Phil\Sitemap\UrlProvider` tagged
  `phil_sitemap.url_provider` after the sitemap's `RouteUrlProvider`, gives the published contents, one section per
  kind, each locale walked in chunks; a kind whose key ends in an underscore and digits, as `news_2026`, is the
  section `news-2026`.
- `FeedController` (the Atom feed of a kind, its `feed_limit` entries with a slug read in one page),
  `PreviewLinks`, `PreviewController` and `phil:content:preview-link` (signed links to a draft); their routes in
  `config/routes.php`; the keys `preview` and `feed_limit`; `ResourceRoutes::resourceKeys()`.
- Console commands: create, edit, publish, unpublish, list, tested in a kernel.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
