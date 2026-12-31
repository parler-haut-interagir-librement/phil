# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/user-lists-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.1-alpha.

### Changed

- The development requirements take `phil/notifications-bundle` 0.9, the minor version released with it, and no
  earlier one.
- The development requirements accept `phil/notifications-bundle` 0.10, the minor version its main branch opens, as well
  as 0.9.

## 0.1.0-alpha - 2026-12-26

### Added

- `PhilUserListsBundle` and its configuration `phil_user_lists`: the store, the connection and the table, the
  membership rules or the application's policy, the export and the erasure of the privacy requests; a wrong value
  stops the build of the container.
- `UserLists` of `phil/user-lists` as a public service, on the configured store, the Symfony clock and the event
  dispatcher; `UserListsStoreInterface` as a public alias, of the library's `DbalUserListsStore` or of
  `InMemoryUserListsStore`.
- `UserListsSchemaListener`: the three tables of the store join the schema the ORM generates for their connection, so
  that a migration creates them.
- Membership rules, every one read before a member goes on a list, together in `AllMembershipRules`: `not_blocked`
  (`NotBlockedPolicy`, a block either way refuses, a mute or an ignore does not), applied by default as soon as
  phil/user-blocks-bundle is installed, and `followed` (`FollowedPolicy`), which reads the application's
  `FollowedMembersInterface`; `RequirementsPass` stops the build when the bundle of a named rule is missing.
- `UserListsPrivacy`: the member's lists and their members in the export, on how many lists of others they are,
  never which ones nor whose; the erasure deletes the member's lists and takes them off everyone's.
- The pages, off by default: the member's lists, a list and its members, "Add to lists" from a profile, the feed of a
  list through the application's `ListFeedInterface`, the lists as JSON and the members of a list as CSV with
  phil/data-table-export; names and profiles through `MemberDirectoryInterface`; texts in English and in French. In a
  shared list and its feed, whom the directory hides from the reader is shown to the owner alone.
- The Twig function `user_lists_shared()`, the lists a member shared, for their profile.
- The Flex recipe, the documentation (installation and tables, configuration, pages, extension points, testing, reference)
  and its French mirror.
