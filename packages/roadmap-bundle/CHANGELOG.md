# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/roadmap-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.1-alpha.

### Changed

- The development requirements accept `phil/ideas-bundle` 0.5, the minor version its main branch opens, as well as 0.4.
- The development requirements accept `phil/notifications-bundle` 0.10, the minor version its main branch opens, as well
  as 0.9.

## 0.2.0-alpha - 2026-12-29

**When upgrading**: on MySQL and MariaDB, run the migration that the next `doctrine:migrations:diff` writes, which
brings the keys to `utf8mb4_bin` and keeps every row. See [Upgrading from 0.1](doc/installation.md#upgrading-from-01).
On PostgreSQL, there is nothing to run.

### Security

- On MySQL and MariaDB, the erasure of `ann` no longer takes the items and the links of `Ann` from her, and the board
  `product` no longer shows the items of `Product`: these columns set no collation, so that they folded case and
  accents. `BinaryKeysListener` gives them `utf8mb4_bin`, and an identifier that differs by final spaces only, which
  this collation ignores, is told apart by its length.
- Requires `phil/ideas-bundle` 0.4.0-alpha: earlier versions, where MySQL took the support of a member for another's,
  are no longer accepted.
- Refuses `phil/notifications-bundle` before 0.9.0-alpha, its latest security release, when installed; earlier
  versions are no longer accepted.

### Fixed

- The pages have no inline style any more, which a strict content security policy refused: their look comes from
  `public/roadmap.css`, which `assets:install` publishes.
- The pages follow the dark theme of the reader, and a long address breaks instead of widening a page of 320 pixels.
- The line breaks of a text are written as `<br>`, so they show in a layout of the application too.

### Changed

- The development requirements take `phil/notifications-bundle` 0.9, the minor version released with it, and no
  earlier one.

## 0.1.0-alpha - 2026-12-26

### Added

- `PhilRoadmapBundle` and its configuration `phil_roadmap`: the store and its entity manager, the policy or the editors
  of every board and of each board, the statuses of the ideas following the roadmap, the listener of the idea box and
  the stand-in of erased members.
- `Roadmap`: items planned in the columns now, next and later, with a title of 3 to 150 characters and a summary of up
  to 5,000; revised, moved, shipped in a release with the HTTPS address of its notes, dropped with a public reason,
  reopened in the column they left or another, deleted with their links.
- `Links`: ideas of phil/ideas-bundle linked to open items of the same board, at most 50 per item, each idea to one
  item even when two editors link it at once; a merged idea refused; the count of an item, the sum of the supports of
  its ideas, read again after each link; `itemOf()` and `itemsOf()` for up to 200 ideas.
- `IdeaEventsListener`: the counts kept in step with the supports given and withdrawn, a merged duplicate handing its
  item to the idea it was merged into, a deleted idea leaving its item.
- `IdeaStatusSync`: the linked ideas in progress for "now", planned for "next" and "later", done once shipped, when
  `sync_idea_statuses` is on; only the ideas still considered change, and the editor must moderate them, checked before
  anything is written.
- `RoadmapPages`: the three columns, the most supported first; the shipped and dropped items, the latest first; one
  item; whether a member edits.
- `RoadmapMaintenance`: the counts of a board read again, an erased member's items and links given to the stand-in,
  which `RoadmapPrivacy` does in the erasure requests of phil/privacy-bundle.
- The Twig templates `@PhilRoadmap/roadmap.html.twig`, `item.html.twig` and `changelog.html.twig`, with a layout of
  their own and their English and French messages in the `phil_roadmap` domain: the three columns with the count of
  each item; an item's page with its column or its state, its release and the link to its notes or the reason it was
  dropped, and the ideas behind it; the items shipped or dropped, the latest first. The application gives the
  addresses of the pages and puts its forms in `roadmap_actions` and `item_actions`; the summary shows as plain text
  until it overrides `item_summary`.
- `NotifyIdeaAuthors`: with phil/notifications-bundle registered, the authors of the linked ideas told, once each,
  through the types `phil_roadmap.idea_linked`, `item_moved`, `item_shipped` and `item_dropped`, declared to that
  bundle with their English and French messages; the stand-in of erased accounts and the identifiers a notification
  cannot carry are left out. `RoadmapItemSubjects` names the item by its title, with the address of its page when
  `notifications.item_route` names the route. Options `notifications.enabled` and `notifications.item_route`.
- The Doctrine ORM store, in two tables whose instants are kept in UTC whatever the timezone of PHP, a link added by an
  insert the key on the idea lets through once, and a memory store, held to the same contract tests.
- PSR-14 events carrying identifiers only: `ItemPlanned`, `ItemRevised`, `ItemMoved`, `ItemShipped`, `ItemDropped`,
  `ItemReopened`, `ItemDeleted`, `IdeaLinked` and `IdeaUnlinked`.
- The Flex recipe `recipe/0.1`: the bundle registered and its configuration written.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
