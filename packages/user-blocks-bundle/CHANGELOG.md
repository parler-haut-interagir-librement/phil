# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/user-blocks-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.0-alpha.

### Added

- `PhilUserBlocksBundle` and its configuration `phil_user_blocks`: the store, the connection and the table prefix, the
  schedule of the purge, the export and the erasure of the privacy requests; a wrong value stops the build of the
  container.
- `UserBlocks` of `phil/user-blocks` as a public service, on the configured store, the Symfony clock and the event
  dispatcher; `UserBlocksStoreInterface` as a public alias, of the Doctrine store or of `InMemoryUserBlocksStore`.
- `DbalUserBlocksStore`: the members' measures and keyword filters in two Doctrine DBAL tables under a prefix, one
  statement per question of the library, rows numbered in the order they were first saved, a save that survives a
  concurrent insert in a save point, instants in UTC, keys compared byte by byte on MySQL and MariaDB, filters in
  JSON read back through `FilterDefinition::fromArray()`, rows the bundle did not write refused with
  `StoredBlockUnreadable`.
- `UserBlocksTables` and `UserBlocksSchemaListener`: the tables and their indexes — owner and target, target, end —
  described once and added to the schema the ORM generates for their connection.
- The purge of the ended measures and filters: the message `PurgeExpiredRestrictions`, carrying nothing, and its
  handler; the schedule `phil_user_blocks` of symfony/scheduler; the command `phil:user-blocks:purge`.
- `UserBlocksPrivacy`, with phil/privacy-bundle and the Doctrine store: the module `user_blocks` exports the measures a
  member holds and their keyword filters, never the measures held on them; its erasure, idempotent, deletes those,
  the measures held on them as a member, and their filters.
- The measures of the instance (`InstanceBlocks`, `InstanceBlock`): the administrators mute or ignore a group or a
  domain for every member, never a member nor with a block, 1,000 at most; each member lifts one for themselves and
  takes it back. `InstanceAwareUserBlocksStore` adds them to `viewerFilter()` and `recipientsToNotify()`, a member's
  own measure on the same target winning; their two tables `<prefix>instance_block` and `<prefix>instance_lift`,
  Doctrine and memory stores, the option `instance.enabled` and the command `phil:user-blocks:instance`.
- The member's settings page, `settings.enabled`: their measures lifted one by one, their keyword filters added and
  removed, the measures of the instance lifted for themselves; CSRF token and `Sec-Fetch-Site` checked, 303 after a
  change, 422 with what is wrong with a refused filter, never cached; texts in English and French. The member is the
  user identifier of the token, or the one the service `settings.current_member` gives.
- The checks of templates `user_blocks_can_interact()`, `user_blocks_verdict()` and `user_blocks_measure()`, the
  viewer's filter compiled once per request; a member blocked no longer offered a reply or a reaction on a message
  sent before the block (Lemmy CVE-2026-54741).
- `SeverOnBlock` and `SeversOnBlockInterface`: once a member blocks another, every feature tagged
  `phil_user_blocks.severs_on_block` undoes what ties them, such as a follow.
- `UserBlocksPrivacy` exports the measures of the instance a member lifted, under `instance_lifts`, and erases them.
- The Flex recipe `recipe/0.1`: the bundle registered, its configuration with the daily purge, and the lines that turn the
  settings page on, commented out.
- The integration suite on MySQL 8.4 and PostgreSQL 17: instants, a save that changes nothing inside a transaction,
  keys apart by case and accent, the binary collation on MySQL, a filter with accents, the three questions of the
  library and the purge, a member exported and erased.
- The documentation in `doc/`: installation, configuration, storage, purge, privacy, extension points, testing and
  reference.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
- A benchmark of a mention, a notification to 1,000 recipients and a member's page over the Doctrine store on SQLite.
