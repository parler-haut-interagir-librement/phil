# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/ideas-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.5.0-alpha.

### Changed

- **Break**: `IdeaRepositoryInterface` gains `change()`, `updatesBy()` and `consultationsBy()`: a store of your own
  implements them.
- The development requirements take `phil/poll-bundle` 0.6, its latest security release, and no earlier one.
- Refuses `phil/poll-bundle` before 0.6, its latest security release, when installed.

### Fixed

- Two members who support an idea at once are both in its count, and `ResponseThresholdReached` is dispatched once: the
  supports are counted on the idea read again under a lock.
- Supporting an idea, withdrawing a support or merging into an idea that another request deletes meanwhile throws
  `IdeaNotFound`, and announces nothing.
- The support button says its count in its accessible name, before what it does: voice control did not find it by the
  text it shows, and a screen reader never said the count. A copy of `support.html.twig` in the application takes the
  change.
- The export of a member gives the changes of status and the responses they wrote as a moderator, under `updates`, the
  consultations they opened or closed, with the question, under `consultations`, and the identifier of each idea,
  written or supported.

## 0.4.0-alpha - 2026-12-29

**When upgrading**: on MySQL and MariaDB, run the migration that the next `doctrine:migrations:diff` writes, which
brings the keys to `utf8mb4_bin` and keeps every row; it stops if two of them differ by final spaces only. See
[Upgrading from 0.3](doc/installation.md#upgrading-from-03). On PostgreSQL, there is nothing to run.

### Security

- On MySQL and MariaDB, the support of `ann` is counted after that of `Ann`, and no longer removes it; erasing one no
  longer erases the other, and the board `News` is no longer read for `news`: these columns set no collation, so that
  they folded case and accents. `BinaryKeysListener` gives them `utf8mb4_bin`.
- **Break**: the identifier of a member that ends with a space is refused, `InvalidIdea`: `utf8mb4_bin` ignores the
  space, and MySQL and MariaDB would take two members for one. What an earlier version wrote under such an identifier is
  never read, counted nor removed for the member without the space; the guide says how to repair it.

### Fixed

- The pages have no inline style any more, which a strict content security policy refused: their look comes from
  `public/ideas.css`, which `assets:install` publishes.
- The pages follow the dark theme of the reader, and a long address breaks instead of widening a page of 320 pixels.
- The line breaks of a text are written as `<br>`, so they show in a layout of the application too.

## 0.3.0-alpha - 2026-12-26

### Added

- `IdeasPrivacy` exports as well as it erases: an access request of `phil/privacy-bundle` 0.6.4 or later gives the ideas
  a member wrote and those they support. `IdeasMaintenance::export()` gives the same data to an application without it.

### Changed

- **Break**: `IdeaRepositoryInterface` gains `ideasBy()` and `supportsAfter()`: a store of your own implements them.
- The development requirements accept `phil/privacy-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.

## 0.2.1-alpha - 2026-12-22

### Changed

- The development requirements take `phil/poll-bundle` 0.5, the minor version released with it, and no earlier one.
- The development requirements take `phil/privacy-bundle` 0.6, the minor version published on 2026-12-11, and no earlier
  one.

### Security

- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.

## 0.2.0-alpha - 2026-12-11

### Added

- The Twig templates `@PhilIdeas/ideas.html.twig`, `idea.html.twig` and `support.html.twig`, with a layout of their
  own and their English and French messages in the `phil_ideas` domain: the ideas of a board with their orders, status
  filters, supports and pages; an idea's page with the notice of a merged idea, its official response or the notice of
  the threshold reached, and its history; the support button, a plain form with `aria-pressed`, shown only while the
  idea is considered. The body shows as plain text until the application overrides the `idea_body` block; its forms go
  in `submit_idea`, `idea_actions` and `comments`.
- `IdeasPrivacy`: with phil/privacy-bundle installed, the module `ideas` of an erasure request, through
  `IdeasMaintenance::forgetMember()`.

## 0.1.0-alpha - 2026-12-08

### Added

- `PhilIdeasBundle` and its configuration `phil_ideas`: the store and its entity manager, the policy or the moderators
  of every board and of each board, the ranker, the budget of supports and the response threshold of every board and
  of each board, or a service that gives them, the consultations and the stand-in of erased members.
- `Ideas`: ideas submitted to a board, with a title of 10 to 150 characters and a text of up to 20,000; revisions and
  deletions by the author while the idea is open, by a moderator after; an idea that duplicates point to, or that an
  open consultation offers, is kept; `show()` follows a merge to the idea to show.
- `Supports`: one support per member and idea, never against, never for one's own idea, never for an idea done,
  declined or merged, even when two requests support at once; the count read again after each change; an optional
  budget of active supports per member and board, counted again once the support is added so that two requests at
  once never spend one more; `supportedAmong()` in one query for up to 200 ideas; `remaining()`.
- `Statuses`: the public statuses open, under review, planned, in progress, done and declined; the same status twice and
  the merged status refused; a reason required to decline; the reason of a status kept as the official response;
  responses that leave the status as it was; the history of an idea; the ideas awaiting a response.
- Supports that change sides when an idea stops being considered, or is considered again, in one update: those of a
  done or declined idea no longer count against the budgets, and count again, even past a budget spent meanwhile, when
  it is reconsidered.
- The response threshold: marked once, `ResponseThresholdReached` dispatched once, the idea listed until it is answered.
- `Merges`: a duplicate merged into an idea of its board; its supports moved once per member, the author of the idea
  gaining none of their own, active only while the idea is considered; the duplicates of the duplicate pointed to the
  idea, always one step away; neither an idea already merged nor an idea of an open consultation merged.
- `IdeaPages`: lists by Hot — the Hot key of `phil/ranking`, stored and refreshed by batches —, Top, New and Active,
  filtered by status; the roadmap, the ideas planned and in progress.
- `Consultations`: a choice among 2 to 20 considered ideas of a board, by a single, multiple or ranked poll, opened and
  closed by a moderator or closed when it falls due; the result kept once by a conditional update, the other closing
  reading it, and `ConsultationClosed` dispatched once.
- `ConsultationPollsInterface` and `PollBundleConsultations`, its adapter for phil/poll-bundle: named ballots, results
  after the closing, the subject `phil_ideas.consultation:<id>`, the poll created and closed in the name of the member
  who opened the consultation.
- `IdeasMaintenance`: refresh of the Hot keys still decaying, in bounded batches, and the forgetting of an erased
  member, whose supports go by batches of 500 and whose ideas, updates, responses and consultations go to the
  stand-in.
- The command `phil:ideas:maintain`, with symfony/console.
- `IdeasPolicyInterface` with `OpenIdeasPolicy`, `BoardRulesInterface` with `ConfiguredBoardRules`.
- `IdeaRepositoryInterface`, with `DoctrineIdeaRepository` — four tables mapped by attributes, indexed for the lists,
  the budgets and the consultations — and `InMemoryIdeaRepository` for tests, both held to the same contract tests.
- The events `IdeaSubmitted`, `IdeaRevised`, `IdeaDeleted`, `IdeaSupported`, `SupportWithdrawn`, `IdeaStatusChanged`,
  `IdeaResponded`, `ResponseThresholdReached`, `IdeaMerged`, `ConsultationOpened` and `ConsultationClosed`, carrying
  identifiers only.
- The package skeleton, the documentation in `doc/`, `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each
  with its French twin beside it.
- Instants kept in UTC: every date column is mapped as `datetime_utc_immutable` and the queries that compare instants
  pass the same type, whatever the time zone of the PHP process.
