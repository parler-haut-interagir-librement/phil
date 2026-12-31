# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/conversation-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.3.2-alpha.

### Changed

- The development requirements accept `phil/notifications-bundle` 0.10, the minor version its main branch opens, as well
  as 0.9.

### Fixed

- The documentation installs the recipes of the kit one at a time, and says that `symfony/http-client` is needed: its
  command named several at once, which `ux:install` refuses.

## 0.3.1-alpha - 2026-12-29

**When upgrading**: nothing to run on MySQL or PostgreSQL, where the indexes are already there under the same names. If
a migration that dropped them ran on MySQL, remove the duplicates written since, then the next diff adds them back. On
SQLite, the next diff writes one migration that rebuilds the tables with their rows; until it runs, the former
constraints still refuse the duplicates.

### Fixed

- `doctrine:migrations:diff` no longer writes a migration that drops the unique indexes that keep a direct conversation
  and a message from being written twice, `uniq_phil_conversation_direct` and `uniq_phil_conversation_message`: every
  diff after the first did, and that migration removed them on MySQL and failed on PostgreSQL. The tables now declare
  them as unique indexes, which is how Doctrine reads them back.

### Security

- [Real time](doc/integrations.md#real-time) asks for a Mercure hub 1.1.10 or later, or FrankenPHP 1.14.3 or later for
  its built-in hub: on Mercure 1.1.7 to 1.1.9, one subscriber can stall publishing for the whole hub
  (GHSA-rfxm-m5vr-5j49, high), which no release of the bundle or of its dependencies closes.
- Refuses `phil/notifications-bundle` before 0.9.0-alpha, its latest security release, when installed; earlier
  versions are no longer accepted.

### Changed

- The development requirements take `phil/notifications-bundle` 0.9, the minor version released with it, and no
  earlier one.

## 0.3.0-alpha - 2026-12-26

### Added

- `phil_conversation.user_blocks` names the service of `phil/user-blocks` whose measures the bundle follows: a block
  refuses the messages between two members both ways, an ignore those of the ignored member, and a mute or a keyword
  filter silences the notification. The page of a conversation and the reception settings block and unblock there. See
  [who may write to whom](doc/conversations.md#who-may-write-to-whom).
- The ports `ParticipantInteractions` and `BlockList`, for an application that keeps its blocks elsewhere.
- `WritingGuard`, asked before each message kept in a conversation that exists: a package built on the bundle closes its
  conversations by it, on the bundle's pages too. `Conversations` takes the guards as its sixth argument. See
  [Closing a conversation](doc/building-on.md#closing-a-conversation).
- `startOpen()` takes the identifier of the conversation as an optional fourth argument.

### Changed

- **Break.** The blocks between members are required: `phil/user-blocks` is a requirement, and `user_blocks` names
  `Phil\UserBlocks\UserBlocks` by default, the service of `phil/user-blocks-bundle`. The container stops without it,
  unless the application aliases `ParticipantInteractions` to its own service. `Reception` takes the interactions as its
  second argument. See [Upgrading from 0.2](doc/installation.md#upgrading-from-02).
- The development requirements take `phil/ux-kit-bundle` 0.11, the minor version released with it, and no earlier one.
- **Break.** The export of a member's data no longer has the key `reception.blocked`: the blocks are read and erased in
  phil/user-blocks. See [Privacy](doc/integrations.md#privacy).
- **Migration.** On MySQL and MariaDB, `participant` of `phil_conversation_participant` and
  `phil_conversation_reception`, and `author` of `phil_conversation_message`, take the `utf8mb4` character set and the
  `utf8mb4_bin` collation. `ConversationTables::configure()` takes the platform as an optional second argument; an
  application that calls it gives it. See [Upgrading from 0.2](doc/installation.md#upgrading-from-02).
- The development requirements take `phil/notifications-bundle` 0.8, the minor version released with it, and no earlier
  one.
- **Break.** `ConversationRepository` has one method for each action: `start()`, `append()`, `join()`, `rejoin()`,
  `read()`, `mute()` and `leave()` replace `save()`, `saveParticipation()` and `add()`. `ConversationStarted` is
  dispatched once the first message is kept, right before its `MessageSent`. See
  [the stores](doc/extension-points.md#conversationrepository-and-receptionrepository).
- The development requirements accept `phil/privacy-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.

### Fixed

- A subject or a body with bytes that are not UTF-8 was kept as it came, and made the export of the member's data and
  the deletion of their account fail. The bytes are replaced on writing, and in the export of the texts already kept.
- Two writes at once undid each other: a page that marked a conversation read, or muted it, brought back a participant
  who was leaving it. Each write changes its own part of the participation.
- The notification of a new message showed the keys `phil_conversation.message.title` and `.body` until the application
  translated them. The bundle gives them in English and French.
- An open conversation loads the latest messages each time its connection to the Mercure hub opens: those sent during a
  cut were missing until the next one when the hub no longer had them to replay. A hub that answered with an error left
  the page without real time; the connection is opened again. See [Real time](doc/integrations.md#real-time).

### Removed

- **Break.** The bundle keeps no list of blocks of its own: `Reception::block()`, `Reception::unblock()`,
  `Reception::blockedEitherWay()`, `ReceptionSettings::blocked()`, `hasBlocked()`, `block()`, `unblock()` and
  `MAX_BLOCKS`, the third argument of `ReceptionSettings`, `ConversationTables::BLOCK` and the table
  `phil_conversation_block` are gone. **The migration `doctrine:migrations:diff` writes drops that table: the blocks
  are lost, and only a backup brings them back.** Before running it, back up the database and put these two queries in its
  `up()`, after `CREATE TABLE phil_user_blocks_restriction` and right before `DROP TABLE phil_conversation_block`.
  [Copying the blocks](doc/installation.md#copying-the-blocks-before-their-table-goes) explains each step.

  ```sql
  -- MySQL and MariaDB
  UPDATE phil_user_blocks_restriction SET level = 'block', ends_at = NULL
  WHERE EXISTS (
      SELECT 1 FROM phil_conversation_block b
      WHERE b.participant = phil_user_blocks_restriction.owner
          AND CONCAT('member:', b.blocked) = phil_user_blocks_restriction.target
  );
  INSERT INTO phil_user_blocks_restriction (owner, target, level, since, ends_at)
  SELECT b.participant, CONCAT('member:', b.blocked), 'block', UTC_TIMESTAMP(), NULL
  FROM phil_conversation_block b
  WHERE NOT EXISTS (
      SELECT 1 FROM phil_user_blocks_restriction r
      WHERE r.owner = b.participant AND r.target = CONCAT('member:', b.blocked)
  );
  ```

  ```sql
  -- PostgreSQL
  UPDATE phil_user_blocks_restriction SET level = 'block', ends_at = NULL
  WHERE EXISTS (
      SELECT 1 FROM phil_conversation_block b
      WHERE b.participant = phil_user_blocks_restriction.owner
          AND 'member:' || b.blocked = phil_user_blocks_restriction.target
  );
  INSERT INTO phil_user_blocks_restriction (owner, target, level, since, ends_at)
  SELECT b.participant, 'member:' || b.blocked, 'block', CURRENT_TIMESTAMP AT TIME ZONE 'UTC', NULL
  FROM phil_conversation_block b
  WHERE NOT EXISTS (
      SELECT 1 FROM phil_user_blocks_restriction r
      WHERE r.owner = b.participant AND r.target = 'member:' || b.blocked
  );
  ```

  ```sql
  -- SQLite
  UPDATE phil_user_blocks_restriction SET level = 'block', ends_at = NULL
  WHERE EXISTS (
      SELECT 1 FROM phil_conversation_block b
      WHERE b.participant = phil_user_blocks_restriction.owner
          AND 'member:' || b.blocked = phil_user_blocks_restriction.target
  );
  INSERT INTO phil_user_blocks_restriction (owner, target, level, since, ends_at)
  SELECT b.participant, 'member:' || b.blocked, 'block', CURRENT_TIMESTAMP, NULL
  FROM phil_conversation_block b
  WHERE NOT EXISTS (
      SELECT 1 FROM phil_user_blocks_restriction r
      WHERE r.owner = b.participant AND r.target = 'member:' || b.blocked
  );
  ```

### Security

- The erasure of a member left the subject of the conversations they had opened, readable by the others. It is wiped
  with their messages; a group loses its subject with the person who opened it. For the people already erased, add
  [this query](doc/installation.md#the-subjects-of-the-people-already-erased) to the migration.
- A message, a reading or a mute at the moment of the erasure of its author wrote the erased participant again. The
  erasure waits for the message and wipes it, or the message is refused.
- Refuses `phil/notifications-bundle` before 0.8.0-alpha, its latest security release, when installed; earlier versions
  are no longer accepted.
- On MySQL and MariaDB, two participants whose identifiers differ by case or accents were one in the tables. A blocked
  member wrote to `MEMBER-42` and `member-42` read it in their inbox, someone opened the conversations of a neighbour
  whose identifier looked like theirs, and erasing `Ab3X` erased the messages of `aB3x`. The columns compare byte by
  byte, and a row read for a participant is kept only when it names exactly that one.

## 0.2.2-alpha - 2026-12-22

### Changed

- The test kernel draws with the UX kit of its own checkout: it read the one of the main checkout first, so that the
  tests run in a worktree proved another version of the kit.
- The development requirements take `phil/ux-kit-bundle` 0.10, the minor version released with it, and no earlier one.
- A test holds the inbox to its number of queries, so that no query is added for each row. The development
  requirements take `phil/dev-tools`, whose `QueryBudget` counts them.

### Security

- [Real time](doc/integrations.md#real-time) asks for FrankenPHP 1.14.2 or later for its built-in hub: that release
  embeds Mercure 1.1.9 and fixes thirteen flaws of FrankenPHP, one of them high, which no release of the bundle or of
  its dependencies closes.
- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.

## 0.2.1-alpha - 2026-12-18

### Changed

- The development requirements take `phil/notifications-bundle` 0.7, the minor version published on 2026-12-16, and no
  earlier one.
- The development requirements take `phil/ux-kit-bundle`, the new name of `phil/ux-kit`, which the suggestions name too.

### Security

- Refuses `symfony/routing` and `symfony/security-core` before 8.2.2 when installed: the package runs them when the
  application has them, and the security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` and
  `CVE-2026-149621`; `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` and `CVE-2026-149627`.

## 0.2.0-alpha - 2026-12-16

### Added

- `Conversations::markRead()` takes the sequence the reader read up to, never past the last message; without it, the
  conversation is read up to its last message as before.
- The route `phil_conversation_read` (`POST /{id}/read`) marks a conversation read up to the message `up_to`, with the
  CSRF token of the forms. The page of a conversation shows its form on the latest messages, hidden when nothing is
  unread, and the Stimulus controller `phil--conversation-bundle--thread`, now on every page of a conversation, posts
  it when the page opens and after each message the real time loads.

### Changed

- The development requirements take `phil/privacy-bundle` 0.6 and `phil/ux-kit` 0.9, the minor versions published on
  2026-12-11, and no earlier ones.

### Security

- Reading a conversation no longer changes its read state without a CSRF check. The pages `phil_conversation_thread`
  and `phil_conversation_messages` marked the conversation read on a `GET`, so a page of another site that loaded them
  in the participant's browser cleared their unread messages. Both now only read; the read state changes through the
  posted form above. An application that overrides `thread.html.twig` keeps the form `phil-conversation__read`, or
  nothing is marked read.
- Requires `symfony/http-foundation` and `symfony/http-kernel` 8.2.2: the security releases of Symfony of 2026-12-16 fix
  the advisories on the earlier versions, which are no longer accepted. The advisories fixed: `symfony/http-foundation`
  `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high), `CVE-2026-149601`, `CVE-2026-149602`,
  `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`; `symfony/http-kernel` `CVE-2026-149617` (high),
  `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`, `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and
  `CVE-2026-151743`.

## 0.1.4-alpha - 2026-12-11

### Security

- Requires Symfony UX 3.9 (`symfony/ux-twig-component`), for its hardening of the requests the components answer;
  earlier versions are no longer accepted.

## 0.1.3-alpha - 2026-12-08

Documentation only.

### Security

- [Real time](doc/integrations.md#real-time) asks for a Mercure hub 1.1.7 or later, or FrankenPHP 1.14.1 or later for
  its built-in hub: that release fixes thirteen flaws of the hub, five of them high, which no release of the bundle or
  of its dependencies closes.

## 0.1.2-alpha - 2026-12-02

### Fixed

- The erasure report of `ConversationPrivacy` names `phil_conversation`, `Redacted`: the erasure wipes there the hash of
  the pair of each direct conversation of the person, a store the report left out. A test reads the erasure in the raw
  rows with `AssertsRawErasure` of `phil/privacy-bundle`.
- Each plural of the catalogue `phil_conversation+intl-icu` (`inbox.unread`, `inbox.new`) names the category `one`
  beside its exact `=1`, as the plural rules of English and French ask for whole numbers and as a translation tool looks
  for; the text of `=1` stays, and `one` takes the singular.

## 0.1.1-alpha - 2026-12-01

### Changed

- The development requirements accept `phil/notifications-bundle` 0.5, `phil/privacy-bundle` 0.4 and `phil/ux-kit` 0.6,
  the minor versions of their main branches and no earlier one, so that the package installs on its own beside those
  packages.
- Requires the latest minor of each dependency (`doctrine/dbal` 4.6), and of each development requirement
  (`doctrine/orm` 3.8, `doctrine/doctrine-bundle` 3.4, `twig/twig` 3.31, `symfony/ux-twig-component` 3.8, …).
- The development requirements take `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on
  2026-11-24.
- Suggests `ext-intl`, with which the translator formats the ICU messages of the labels that follow a count.

### Fixed

- The labels that follow a count (`inbox.unread`, `inbox.new`) are ICU messages of the catalogue
  `phil_conversation+intl-icu`, given `{count}`: a count of 0 no longer makes the translator throw an
  `InvalidArgumentException`, which answered 500, and French puts 0 and a fraction in the singular, as its plural rules
  ask. A number is printed in the format of the locale (`1,000,000`, `1 000 000`). An application that overrides one of
  these keys moves it to its own `phil_conversation+intl-icu` catalogue, in ICU MessageFormat.

## 0.1.0-alpha - 2026-11-20

### Added

- Direct and group conversations: two participants share one direct conversation, unique by the hash of the pair, and
  two first messages written at once go in the conversation the first one started, the other removed under a savepoint
  (`DirectConversationExists`); a group holds 2 to `limits.group_size` participants, its subject optional;
  `startOpen()` and `join()` for the packages built on the bundle.
- Participants named by a stable identifier, `ParticipantId`, which refuses an identifier with `@`.
- The subjects and bodies sealed at rest by Symfony's KeyManagement component, in the format
  `pcv1.a256gcm.<master key>.<envelope>`, whose version and algorithm are authenticated, each text bound to its row;
  `phil_conversation.encryption` required, the container stopped without its key management client.
- The rotation of the master key: `KeyRotation` and `phil:conversation:rotate-keys`, by batches, with `--dry-run`.
- Reception settings: everyone, contacts through `ContactRelation`, or nobody may start a conversation; up to 1 000
  blocks, either way, which also stop a direct conversation and the notifications of a group.
- Read and unread by sequence, the inbox and its unread count, muting and leaving; the inbox and the conversations
  read by page.
- `ConversationStarted` and `MessageSent`, by identifiers only.
- The DBAL stores, the five tables of `ConversationTables` built with `Schema::editor()` and added to the schema the ORM
  generates, moments in UTC; tested on SQLite, MySQL 8.4 and PostgreSQL 17.
- The pages: inbox, conversation, writing to a member, reception settings, with the stateless CSRF token
  `phil_conversation`, the recipes `Button`, `Badge` and `Textarea` of the kit, and labels in English and French.
- The notification of each message through phil/notifications-bundle, its type declared, its subject named by
  `ConversationSubjects`.
- The Mercure update of each message on each participant's topic, a hub that cannot be reached logged, and the Stimulus
  controller that loads the new messages.
- The export and the erasure of a member's conversations through the contracts of phil/privacy-bundle.
- The ports `CurrentParticipant`, `ParticipantDirectory`, `ContactRelation`, `MessageSealer` and `ConversationReader`.
- The Flex recipe in `recipe/0.1`: the bundle registered, `config/packages/phil_conversation.yaml` and the routes.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
