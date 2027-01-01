# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/wiki-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.6.0-alpha.

**When upgrading**: every call of `Pages::edit()` changes. See [From 0.5 to 0.6](UPGRADE.md#from-05-to-06).

### Changed

- **Breaking**: `Pages::edit()` requires `baseFingerprint`, right after `baseRevision` and before `summary`. Without it,
  an edit was saved over an autosave that had amended the same revision since it was read.
- The development requirements accept `phil/audit-bundle` 0.5, the minor version its main branch opens, as well as
  0.4.

### Fixed

- With a store of your own, `TitleLinker::apply()` throws `PageConflict` when the page is autosaved while its titles are
  linked, instead of saving over the newer text. `DoctrineWikiRepository` already refused it.

## 0.5.0-alpha - 2026-12-29

**When upgrading**: on MySQL and MariaDB, run the migration that the next `doctrine:migrations:diff` writes, which
brings the keys to `utf8mb4_bin` and keeps every row. See [Upgrading from 0.4](doc/installation.md#upgrading-from-04).
On PostgreSQL, there is nothing to run.

### Added

- `Revision::fingerprint()`, and the `baseFingerprint` argument of `Pages::edit()`: the content an edit was made on.
- `PageLockInterface`, which a store of your own implements so that two saves of one page wait for each other.
  `DoctrineWikiRepository` does.

### Changed

- Requires `doctrine/dbal` 4.6 or later, which `doctrine/orm` installed already.
- The development requirements take `phil/edit-lock-bundle` 0.4, the minor version released with it, and no earlier one.

### Security

- On MySQL and MariaDB, erasing `Ann` no longer erases `ann` from their revisions, and the wiki `Club` no longer opens
  nor lists the pages of `club`; a page is filed under `Été` and `Ete` at once, which was refused as a duplicate: these
  columns set no collation, so that they folded case and accents. `BinaryKeysListener` gives them `utf8mb4_bin`.
- An erasure never takes the revisions of a member whose identifier differs by final spaces only, which `utf8mb4_bin`
  ignores.

### Fixed

- An edit no longer writes over an autosave made since its author opened the page. An autosave amends the latest
  revision under the same number, so the number alone did not tell. **Send the fingerprint with the form** and give it
  to `Pages::edit()`: a call that names the number only still works, and still does not see an amendment made before it.
- Two saves of one page at once no longer lose one of them: the page is locked and read again before it is written. An
  edit or a restoration that comes second throws `PageConflict`; an autosave applies its change to the newer content.
- The pages have no inline style any more, which a strict content security policy refused: their look comes from
  `public/wiki.css`, which `assets:install` publishes.
- The pages follow the dark theme of the reader, and a long address breaks instead of widening a page of 320 pixels.
- A new block saved first inside a toggle or a column is written there instead of failing.

## 0.4.2-alpha - 2026-12-26

### Changed

- Accepts `phil/ujo` 0.4, the minor version its main branch opens, as well as 0.3.
- The development requirements accept `phil/privacy-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.
- The development requirements name `phil/bench`, which runs the benchmarks.

### Security

- Refuses `phil/audit-bundle` before 0.4.2-alpha, its latest security release, when installed; earlier versions are no
  longer accepted.

## 0.4.1-alpha - 2026-12-22

### Changed

- The development requirements take `phil/audit-bundle` 0.4, the minor version published on 2026-12-18, and no earlier
  one.

### Security

- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.

## 0.4.0-alpha - 2026-12-18

### Added

- `Pages::eraseRevision()` erases one older revision of a page, to answer a request under Law 25 or the GDPR: its
  content, title and summary are emptied, and `Revisions::revision()`, `compare()`, `compareHtml()` and
  `Pages::restore()` throw `RevisionErased` for it. The history keeps its number, author and dates, and the template
  shows nothing more. The policy decides by the new `WikiAction::EraseRevision`; the latest revision is refused. The
  `PageRevisionErased` event carries identifiers only.
- `phil_wiki.audit`: `AuditRevisionErasures` writes each erased revision to the trail of `phil/audit-bundle`, without
  what was erased.
- `phil_wiki.privacy`: `WikiPrivacy`, the `wiki` module of the erasure requests of `phil/privacy-bundle`, gives the
  member's revisions to the stand-in.

### Changed

- The revision table gains the nullable column `erased_at`: an application adds it by a migration.
- A policy of the application answers the new action `WikiAction::EraseRevision`: one whose `match` has no default arm
  adds it.
- The development requirements take `phil/edit-lock-bundle` 0.3, the minor version published on 2026-12-16, and no
  earlier one.

### Security

- Requires `phil/ujo` 0.3.0-alpha, its latest security release; earlier versions are no longer accepted.

## 0.3.0-alpha - 2026-12-16

### Added

- `Pages::nestedBlocks()`: the identifiers of the blocks nested in a block of a page's latest revision, at any depth.

### Changed

- `WikiRepositoryInterface::wanted()` takes the identifiers of the pages whose links it counts, after the wiki, and the
  interface gains `wantedSources()`, the pages that link to a wanted title, and `bySlug()`, the pages in slug order. A
  repository of the application implements both and the new argument.
- `WikiBlockStore` implements `BlockStore::descendants()` with `Pages::nestedBlocks()`, and passes it to the next
  store for any other resource; it needs `phil/edit-lock-bundle` 0.3.
- Requires `phil/text-diff` 0.3 and `phil/ujo` 0.2, the minor versions published on 2026-12-15, and no earlier ones.

### Security

- A rename can no longer take a title kept from creation. `Pages::rename()` asked the policy for `Move` on the page
  alone, so a member who could move it renamed it to a title `phil/page-protection` kept from creation, which they could
  not create. A rename that changes the slug now asks for `Create` on the new title too, and is refused with
  `ActionNotAllowed` when the protection or the policy stops it.
- The wanted pages no longer give away the titles written in pages the reader may not open. `WikiPages::wanted()`
  counted the links of every page of the wiki, so a title linked only from a private page was listed to every reader.
  It now counts only the links of the pages the reader may open, of the first thousand of them by identifier.
- `TitleLinker` no longer proposes nor links the titles of pages the member may not open. `propose()` matched the text
  against the titles of every page of the wiki, so its proposals gave away the title and slug of a private page, and
  `apply()` wrote them into the content. Both now match only the titles of the pages the reader, or the member applying,
  may read.
- A writer holding the lease of a toggle or of columns can no longer replace or remove, with it, a block another writer
  holds inside it. `WikiBlockStore` now tells `phil/edit-lock-bundle` the blocks a page keeps inside a block, which
  refuses the save or the removal while another holder holds one of them.
- Requires `symfony/routing` 8.2.2: the security releases of Symfony of 2026-12-16 fix the advisories on the earlier
  versions, which are no longer accepted. The advisories fixed: `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620`
  and `CVE-2026-149621`.

## 0.2.0-alpha - 2026-12-11

### Added

- `page_protection`: the protections of `phil/page-protection` before the application's policy, through
  `ProtectedWikiPolicy` — editing, moving and deleting a page each pass the protection of their gesture on its
  identifier, creating one the protection of its title, from `ProtectedWikiPolicy::titleSubject()` —, and
  `WikiViewersInterface`, with `MemberViewers` by default, for the members the protections judge.
- The Twig templates `@PhilWiki/page.html.twig`, `history.html.twig` and `compare.html.twig`, with a layout of their own
  and their English and French messages in the `phil_wiki` domain: a page with its breadcrumbs, its protection — the
  decision of the reader when `phil/page-protection` protects it —, its categories, its children and its backlinks; the
  history with a link to the changes of each revision; a comparison. The application's forms go in `page_actions` and
  `revision_actions`.

### Changed

- The policy is asked for `Create` with the page about to be created, not saved yet, instead of null, so that it judges
  its title.

## 0.1.0-alpha - 2026-12-08

### Added

- Pages in wikis the application names, with titles, slugs transliterated by symfony/string (a title in ASCII alone is
  slugged the same in a few string calls, without it), and their content as UJO (Universal JSON Output) documents
  checked by `phil/ujo`, at most 1 MiB.
- Full revisions: every save keeps the whole page, its author, its title and a summary; an edit names the revision it
  was made on and is refused when a newer one came in between.
- Autosaves that amend the author's latest revision within a window, for collaborative editors.
- The history of a page, comparisons of two revisions by `phil/text-diff`, as changes or HTML, and the restoring of a
  revision as a new one.
- Renames that leave the former slug redirecting to the page.
- A free tree: pages before or after their siblings, moved with their subtree, children handed to the parent when a page
  is deleted, a most depth and optional level names.
- Protected pages, and categories found whatever their case.
- `[[Title]]`, `[[Title|label]]` and `[[Title#anchor]]` links, indexed at each save: backlinks, wanted pages, orphans,
  and suggestions for a mistyped title.
- `TitleLinker`: the titles of the other pages proposed and linked on demand, outside headings, code and links.
- `WikiLinkRenderer`: the links of rendered HTML turned into anchors, missing pages marked `is-wanted`.
- Listings that hold only the pages the policy lets the reader read; `WikiPolicyInterface` and `OpenWikiPolicy`.
- PSR-14 events with identifiers only: `PageCreated`, `PageRevised`, `PageMoved`, `PageProtected`, `PageDeleted`.
- The revisions of an erased account given to a stand-in member.
- `DoctrineWikiRepository`, mapped by attributes, and `InMemoryWikiRepository`.
- `WikiBlockStore`: the block store of `phil/edit-lock-bundle`, when installed.
- The configuration `phil_wiki`, the documentation in `doc/`, a fuzz target and a benchmark.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
- Instants kept in UTC: every date column is mapped as `datetime_utc_immutable` and the queries that compare instants
  pass the same type, whatever the time zone of the PHP process.
