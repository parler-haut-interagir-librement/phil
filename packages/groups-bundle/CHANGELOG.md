# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/groups-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.6.0-alpha.

**When upgrading**: on every database, PostgreSQL included, run the migration that the next `doctrine:migrations:diff`
writes, with the statement that fills `joined_at` added to it, before the new code serves a page. See
[Upgrading from 0.5](doc/installation.md#upgrading-from-05).

### Added

- `Membership::joinedAt()`, the date a member joined, which a change of role leaves as it is; the export of a person
  gives it as `joined_at`.

### Changed

- **Break**: `GroupRepositoryInterface` gains `transactional()`, `lock()` and `currentMembership()`: a store of your own
  implements them.
- `GroupCreationPolicyInterface::refusal()` may give a `TranslatableInterface`, such as the new `CreationRefusal`, which
  the page says in its language; a policy that gives a string stays valid. Code that calls it itself takes both.
- Requires `symfony/translation-contracts`.

### Fixed

- Two organizers who leave, are removed or step down at once no longer leave a group without any: each change of a group
  waits for the other and reads the roles again.
- Creating or deleting a group is done whole or not at all: a failure in between left a group without an organizer, or
  one without its meetings.
- The members of a group are listed by the date they joined, as documented: a change of role moved them to the end.
- Two erasures of the same person at once announce each membership and each group orphaned once.
- The page that refuses the creation of a group gives the reason in the language of the reader, and the one that refuses
  an approval no longer repeats it in English. A copy of `refused.html.twig` in the application takes the change.

## 0.5.0-alpha - 2026-12-29

**When upgrading**: on MySQL and MariaDB, run the migration that the next `doctrine:migrations:diff` writes, which
brings the keys to `utf8mb4_bin` and keeps every row; it stops if two of them differ by final spaces only. See
[Upgrading from 0.4](doc/installation.md#upgrading-from-04). On PostgreSQL, there is nothing to run.

### Changed

- `doctrine/dbal` moves from the development requirements to the requirements: the listener of the keys reads its
  platforms. The ORM already installs it.

### Security

- On MySQL and MariaDB, `ann` no longer has the role of `Ann` in a group, private ones included, and exporting or
  erasing one no longer touches the memberships, the attendance and the groups of the other: these columns set no
  collation, so that they folded case and accents. `BinaryKeysListener` gives them `utf8mb4_bin`.
- What is of a member is never read, replaced nor removed under an identifier that differs by final spaces only, which
  `utf8mb4_bin` ignores: adding the second of the two to a group throws the `UniqueConstraintViolationException` of
  Doctrine.

### Fixed

- The pages have no inline style any more, which a strict content security policy refused: their look comes from
  `public/groups.css`, which `assets:install` publishes.
- The pages follow the dark theme of the reader, and a long address breaks instead of widening a page of 320 pixels.

## 0.4.0-alpha - 2026-12-26

### Added

- With `phil/privacy-bundle` 0.6.4 or later installed, `GroupsPrivacy` joins the requests of a person: the export of
  their memberships and their attendance, and their erasure. `Groups::export()` gives the same data to an application
  without it.

### Changed

- **Break**: `MeetingRepositoryInterface` gains `attendanceOfMember()`, and `GroupRepositoryInterface::membershipsOf()`
  takes the group to start after and lists by group.
- **Break**: `GroupRepositoryInterface` and `MeetingRepositoryInterface` gain `replaceMember()`: a store of your own
  implements it.
- The development requirements name `phil/bench`, which runs the benchmarks.
- The development requirements accept `phil/privacy-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.

### Fixed

- `Groups::forgetMember()` leaves the person nowhere: the groups and the meetings they created, the invitations they
  sent and the attendance they recorded kept their identifier; each now names `deleted-member`. The memberships past
  the first 1,000 are removed too.

### Security

- Refuses `symfony/security-core` before 8.2.2 when installed: the pages of the groups run it, and the security releases
  of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted. The advisories
  fixed: `CVE-2026-149612`, `CVE-2026-151742` and `CVE-2026-149627`.

## 0.3.0-alpha - 2026-12-22

### Added

- The pages of the groups, served with TwigBundle and SecurityBundle under the routes of `config/routes.php`: the
  directory, the page of a group, the form that creates or changes a group, and the forms that join, leave and approve
  a request, each with its CSRF token; `phil_groups.pages` turns them off or sets their layout.
- A refused form shows again with what was typed and, under each refused field, the rule it breaks; a text over its
  limit is refused whole, never shortened into one that passes. The slug `new` is reserved for the form.
- A refused permission has a page of its own (`403`) that says who may act and what to do, with the reason of the
  creation policy; a change the membership does not allow shows the page of the group with the reason (`409`).
- The `request_actions` block in `group.html.twig`, and the `create_url` variable of `directory.html.twig`.

### Security

- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.

## 0.2.0-alpha - 2026-12-08

### Added

- The Twig templates `@PhilGroups/group.html.twig` and `directory.html.twig`, with a layout of their own and their
  English and French messages in the `phil_groups` domain: the page shows the role or pending status, the modules, the
  members and, to whoever manages them, the requests; the application renders them from its own controllers and puts
  its forms in the `actions` block.

## 0.1.0-alpha - 2026-12-02

### Added

- Groups with a slug, a name, a description, a visibility — public, unlisted, private or secret — and a way of joining
  — open, on request or on invitation; a secret group is reported as not found to whoever is neither a member nor
  invited.
- Memberships: joining, asking, inviting, approving, leaving and removing; the roles organizer, co-organizer and
  member; the last organizer kept; `forgetMember()`, which removes a person's memberships and attendance and names the
  groups left without an organizer.
- Creation behind `GroupCreationPolicyInterface`: the privilege `create_group` of `phil/trust-levels` by default, an
  open policy, or the application's own.
- Each group a space of `phil/spaces` of kind `group`: default modules enabled at creation, permissions read from the
  roles of the space, and the module `meetings` with `meetings.manage` and `meetings.attendance`.
- Meetings once or recurring by an RFC 5545 rule of `phil/recurrence`, kept on the wall clock of a named time zone;
  bounded occurrences per meeting and per group; attendance recorded once an occurrence started, for active members,
  and read by organizers only by default.
- `GroupPages`: the page of a group as a person sees it, its members, its requests and the directory.
- Doctrine and memory stores, with the Doctrine attribute mapping added to the ORM.
- PSR-14 events with identifiers only: `GroupCreated`, `GroupDeleted`, `GroupOrphaned`, `MembershipChanged`,
  `MeetingScheduled`, `MeetingCancelled`, `AttendanceRecorded`.
- The bundle configuration `phil_groups`: store, entity manager, spaces service, creation policy and default modules.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
