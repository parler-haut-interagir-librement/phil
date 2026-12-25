# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/curated-lists` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.0-alpha.

### Changed

- **Breaking**: `Entry::withNote()` takes the member who writes the note as its third argument. `Entry` has a last
  property, `noteBy`, and a store of your own keeps it with the note.
- `DbalCuratedListsStore` keeps the author of a note in a new column, `note_by`, of `phil_curated_list_entry`;
  `configureSchema()` adds it to a table that lacks it.
- `forgetMember()` also empties the notes the member wrote on the entries of others.
- The development requirements name `phil/bench`, which runs the benchmarks.

### Fixed

- `exportOf()` gave a member the notes another member had written on the entries they once added to a list, even after
  they had left it. Such an entry now comes without its `note`, as does one whose note has an author the store does not
  know.

### To do when upgrading

- Make and run a migration for the new column: see "Upgrading from 0.1" in [doc/storage.md](doc/storage.md).
- Read `note` as optional in the `contributions` of `exportOf()`.

## 0.1.0-alpha - 2026-12-11

### Added

- `CuratedLists`, the service: `create()`, `update()`, `delete()`, `get()`, `listsOf()`, `publicListsOf()`,
  `listsCuratedBy()`, `listsContaining()`, `addCollaborator()`, `removeCollaborator()`, `add()`, `annotate()`,
  `remove()`, `move()`, `entries()`, `entryOf()`, `exportOf()`, `forgetMember()` and `forgetItem()`; two hundred lists
  per member, twenty collaborators and 1 000 entries per list.
- `ListDefinition`: a title of 1 to 100 characters on one line, a description of up to 1 000 characters, an access
  and whether the list is ranked; `fromArray()` reads it strictly, `toArray()` gives it back.
- `Access`: private, the default, closed or open.
- `CuratedList`, a list kept: its identifier, a ULID, its owner, its definition, its collaborators, when it was made
  and last changed; `isCurator()`, `isPublic()`, `isVisibleTo()`, `withDefinition()`, `withCollaborators()`,
  `toArray()`.
- `Entry`, an item on a list with a note of up to 1 000 characters, who added it and when; `note()`, `withNote()`,
  `toArray()`.
- `ItemRef`, an item of the application by type and identifier, never copied; `key()`, `equals()`.
- A private list the member does not curate reads the same as no list: `Exception\ListNotFound` either way.
- `Contract\ContributionPolicyInterface`, asked before a member who does not curate an open list adds to it, and
  `CuratorsOnlyPolicy`, the default, which refuses every member who does not curate the list until the application
  plugs in its rule; `AnyMemberPolicy` lets any member add, on purpose; `Exception\ContributionRefused` names no
  reason.
- `Export\MarkdownExport` and `Export\OpmlExport`, with `Contract\ItemPresenterInterface` and `ItemView`, the label
  and the web address of an item, made safe.
- `Contract\CuratedListsStoreInterface` and `InMemoryCuratedListsStore`; the store holds the bounds, counting and
  writing as one step: `add()`, `addEntry()` and `addCollaborator()` refuse what would pass a bound, `addEntry()` an
  item on the list already, and `update()` writes only the definition, keeping a collaborator added meanwhile.
- `Dbal\DbalCuratedListsStore`, the store on Doctrine DBAL (suggested): four tables added by `configureSchema()`, a
  unique key on the list and the item, identifiers compared byte for byte, entries and collaborators added under a lock
  of the list's row, the lists of an owner made under a lock of the owner's row, from their first; tested on SQLite,
  MySQL and PostgreSQL, with two connections at once on the servers.
- The documentation of the storage, `doc/storage.md`.
- `Identifier`, the checks of members, list and entry identifiers.
- The events `ListCreated`, `ListUpdated`, `ListDeleted`, `CollaboratorAdded`, `CollaboratorRemoved`, `EntryAdded`,
  `EntryUpdated` and `EntryRemoved`, with identifiers only.
- The exceptions `InvalidCuratedList`, `ListNotFound`, `EntryNotFound`, `ListLimitReached` and `ContributionRefused`,
  under `Exception\CuratedListsExceptionInterface`.
- The fuzz targets `curated-list-definition` and `curated-markdown-export`, and the benchmark `CuratedListsBench`.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
