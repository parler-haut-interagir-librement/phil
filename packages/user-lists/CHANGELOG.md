# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/user-lists` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## 0.1.0-alpha - 2026-12-11

### Added

- `UserLists`, the service: `create()`, `update()`, `delete()`, `get()`, `listsOf()`, `sharedListsOf()`,
  `memberCounts()`, `add()`, `addMany()`, `remove()`, `members()`, `recipientsOf()`, `listsContaining()`,
  `exclusiveMembersOf()`, `exportOf()` and `forgetMember()`; a hundred lists per member, 5 000 members per list, a
  hundred members per call, all or none.
- `ListDefinition`: a title of 1 to 100 characters on one line, a description of up to 500 characters, a visibility,
  whether the list is exclusive, and which replies its feed shows; `fromArray()` reads it strictly, `toArray()` gives
  it back.
- `Visibility` (private, the default, or shared) and `RepliesPolicy` (followed, list, the default, or none).
- `UserList`, a list kept: its identifier, a ULID, its owner, its definition, when it was made and last changed;
  `isShared()`, `isVisibleTo()`, `withDefinition()`, `toArray()`.
- A private list of someone else reads the same as no list: `Exception\ListNotFound` either way.
- `Contract\MembershipPolicyInterface`, asked before each member put on a list, and `AnyMemberPolicy`, the default;
  `Exception\MemberRefused` names no reason.
- `Contract\UserListsStoreInterface` and `InMemoryUserListsStore`; the store holds the bounds, counting and writing as
  one step: `add()` refuses a list past the owner's bound, `addMembers()` a batch past the list's, and gives back the
  members it put on, the only ones announced.
- `Dbal\DbalUserListsStore`, the store on Doctrine DBAL (suggested): three tables added by `configureSchema()`,
  identifiers compared byte for byte, the members of a list added under a lock of its row, the lists of an owner made
  under a lock of the owner's row, from their first; tested on SQLite, MySQL and PostgreSQL, with two connections at
  once on the servers.
- `Identifier`, the checks of members and list identifiers.
- The events `ListCreated`, `ListUpdated`, `ListDeleted`, `MemberAdded` and `MemberRemoved`, with identifiers only.
- The exceptions `InvalidUserList`, `ListNotFound`, `ListLimitReached` and `MemberRefused`, under
  `Exception\UserListsExceptionInterface`.
- The fuzz target `list-definition` and the benchmark `UserListsBench`.
- The documentation of the storage, `doc/storage.md`.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
