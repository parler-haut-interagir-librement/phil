# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/forum-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.4.0-alpha.

**When upgrading**: run the migration that the next `doctrine:migrations:diff` writes, which adds `edited_by` and the
number of the text to the threads and the replies, and the table `phil_record_version`; every row is kept. See
[Upgrading from 0.3](doc/installation.md#upgrading-from-03).

### Added

- Each revision of a thread or of a reply keeps the text it replaces, with its author and its date; it was lost, only
  the date of the edit remained. `ForumPages::history()` gives the former texts to the author and the moderators, to the
  moderators alone once the post is hidden, and `@PhilForum/history.html.twig` shows them.
- A correction by the author within five minutes, before anyone answered, leaves neither a former text nor the mention
  of an edit; `correction_seconds` sets the time.
- `Post::editedBy()` and `Thread::editedBy()` name who last changed the text.
- `ForumMaintenance::exportMember()` gives what a member wrote, former texts included, and `privacy: true` registers
  `ForumPrivacy`, which answers the erasure and access requests of `phil/privacy-bundle`.
- `ForumMaintenance::emptyMerged()`, and `phil:forum:maintain --merged`, empty the threads merged before this version.

### Security

- A thread merged into another keeps neither its title, nor its link, nor its text: a copy stayed in the database, which
  its author could neither correct nor delete, even once they had deleted the reply made of it. `phil:forum:maintain`
  empties the threads merged before; without it, call `ForumMaintenance::emptyMerged()` until it returns 0.

### Changed

- **Break**: a `ForumRepositoryInterface` of the application adds `mergedWithText()`, and `ForumThreadTarget` takes the
  `ForumPostTarget`: a report on a thread merged since shows, hides or deletes the reply made of its opening.
- **Break**: `Post::revise()` and `Thread::revise()` take who revises and when, and tell whether the text changed. A
  `ForumRepositoryInterface` of the application adds `revise()`, `isAnswered()`, `formerTexts()`, `moveFormerTexts()`
  and `writtenBy()`, and deletes the former texts in `reassign()`, `remove()` and `removePost()`.
- A change of the tags alone is no edit any more: it dates nothing.
- Requires `phil/doctrine-behaviours`, whose versions hold the former texts.
- Deleting a post, or erasing the account of its author, deletes its former texts.

## 0.3.0-alpha - 2026-12-29

**When upgrading**: on MySQL and MariaDB, run the migration that the next `doctrine:migrations:diff` writes, which
brings the keys to `utf8mb4_bin` and keeps every row; it stops if two of them differ by final spaces only. See
[Upgrading from 0.2](doc/installation.md#upgrading-from-02). On PostgreSQL, there is nothing to run.

### Security

- Refuses `phil/moderation-bundle` before 0.6.0-alpha when installed, where MySQL let a member out of the sandbox with
  another; earlier versions are no longer accepted.
- On MySQL and MariaDB, `ann` votes after `Ann`, has read marks of their own, and no longer removes the votes of `Ann`;
  erasing one no longer erases the other, and the forum `News` is no longer read for `news`: these columns set no
  collation, so that they folded case and accents. `BinaryKeysListener` gives them `utf8mb4_bin`.
- **Break**: the identifier of a member that ends with a space is refused, `InvalidForum`: `utf8mb4_bin` ignores the
  space, and MySQL and MariaDB would take two members for one. What an earlier version wrote under such an identifier is
  never read, counted nor removed for the member without the space; the guide says how to repair it.

### Changed

- `doctrine/dbal` moves from the development requirements to the requirements: the listener of the keys reads its
  platforms. The ORM already installs it.
- The development requirements name `phil/bench`, which runs the benchmarks.

### Fixed

- The pages have no inline style any more, which a strict content security policy refused: their look comes from
  `public/forum.css`, which `assets:install` publishes.
- The pages follow the dark theme of the reader, and a long address breaks instead of widening a page of 320 pixels.

## 0.2.3-alpha - 2026-12-22

### Changed

- The development requirements take `phil/moderation-bundle` 0.5, the minor version released with it, and no earlier
  one.

### Security

- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.

## 0.2.2-alpha - 2026-12-18

### Changed

- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.2.

## 0.2.1-alpha - 2026-12-16

### Changed

- Requires `phil/url` 0.2, the minor version published on 2026-12-15, and no earlier one.

## 0.2.0-alpha - 2026-12-11

### Added

- The Twig templates `@PhilForum/threads.html.twig` and `thread.html.twig`, with a layout of their own and their English
  and French messages in the `phil_forum` domain: the threads of a forum with their orders, counts and pages, the
  pinned first; a thread with its notices — closed, archived, hidden, timer, slow mode —, its link marked
  `rel="ugc nofollow noopener noreferrer"`, and its replies, each linked to the post it answers when that post is on
  the page. Bodies show as plain text until the application overrides the `post_body` block; its forms go in
  `thread_actions`, `post_actions` and `reply_form`, the last shown only while the thread takes replies.

## 0.1.0-alpha - 2026-12-08

### Added

- `PhilForumBundle` and its configuration `phil_forum`: the store and its entity manager, the policy or the moderators
  of every forum and of each forum, the ranker, the new accounts by service or by trust level with their daily limits
  and links, the blocks, the moderation queue and the stand-in of erased members.
- `Forums`: a tree of forums up to eight levels deep and 500 forums under a parent, with a description, tags offered or
  required, a slow mode and an archiving delay; moves that refuse cycles; deletion of empty forums.
- `Threads`: threads holding a link normalised by `phil/url`, a text or both, with up to five tags; revisions and
  deletions by the author or a moderator; pins, closings, openings, archiving, moves, hiding, slow mode and one timer
  per thread for moderators.
- `Replies`: replies keeping the post they answer, up to 10,000 per thread; revisions, deletions, hiding.
- `Votes`: one vote per member and post, never against, never for one's own, a hidden or an archived post.
- `ForumPages` and `ThreadPage`: listings by Latest, New, Top and Hot — the Hot key of `phil/ranking` — with the pinned
  threads first, pages of a thread by date or by the Best sort of the votes, merges followed, hidden posts for the
  moderators only, and where a reply lives now.
- `Splits`: merges and splits that keep every post's identifier, votes and parent.
- `ReadMarks`: one mark per member and thread, the unread threads, the unread count and the first unread reply.
- `PostingRules`: the daily limits and the links of new accounts, the slow mode with its wait in `retryAfter`, and the
  blocks between members.
- `ForumMaintenance`: timers fallen due, archiving after inactivity, refresh of the Hot keys still decaying, each in a
  bounded batch, and the forgetting of an erased member.
- The command `phil:forum:maintain`, with symfony/console.
- `ForumPolicyInterface` with `OpenForumPolicy`, `NewcomersInterface` with `NoNewcomers` and `TrustLevelsNewcomers`,
  `InteractionsInterface` with `AllInteractions` and `UserBlocksInteractions`.
- `ForumThreadTarget` and `ForumPostTarget`: the types `forum.thread` and `forum.post` of phil/moderation-bundle.
- `ForumRepositoryInterface`, with `DoctrineForumRepository` — five tables mapped by attributes, indexed for the
  listings, the timers and the limits — and `InMemoryForumRepository` for tests, both held to the same contract tests.
- The events `ThreadStarted`, `ReplyPosted`, `ThreadDeleted`, `PostDeleted`, `ThreadClosed`, `ThreadOpened`,
  `ThreadArchived`, `ThreadMoved`, `VisibilityChanged`, `ThreadsMerged` and `ThreadSplit`, carrying identifiers only.
- The documentation in `doc/`: installation, configuration, using the forums, extension points, testing and reference.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
- A benchmark of the Hot listing of 1,000 threads, of a thread of 200 replies sorted by votes and of a reply posted,
  on SQLite.
- Instants kept in UTC: every date column is mapped as `datetime_utc_immutable` and the queries that compare instants
  pass the same type, whatever the time zone of the PHP process.
