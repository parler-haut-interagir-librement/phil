# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/wiki-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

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
