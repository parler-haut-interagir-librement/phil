# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/elections-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.1-alpha.

### Changed

- Requires `phil/poll-bundle` 0.6, its latest security release; earlier versions are no longer accepted.

## 0.2.0-alpha - 2026-12-26

### Added

- With `phil/privacy-bundle` 0.6.4 or later installed, `ElectionsPrivacy` joins the requests of a person: the export of
  the elections they created, their candidacies and their decisions, and their erasure. `ElectionMaintenance::export()`
  gives the same data to an application without it.

### Changed

- **Break**: `ElectionRepository` lists what a member did, by `createdBy()`, `candidaciesOf()` and `decidedBy()`: a
  store of your own implements the three.
- The development requirements accept `phil/privacy-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.

### Fixed

- Several candidates of one election can be forgotten: each candidacy is given to a stand-in of its own, the stand-in
  followed by the identifier of the candidacy. The second erasure failed on the unique key of the candidacies, every
  time it was tried again.
- A member who sends their ballot twice is always told that they voted, by `AlreadyVoted`: `Ballots::vote()` said the
  ballot was closed when the second click came after the close, or that the choices were wrong when they were.

## 0.1.1-alpha - 2026-12-22

### Security

- Requires `phil/poll-bundle` 0.5.0-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.0-alpha - 2026-12-18

### Added

- `PhilElectionsBundle` and its configuration `phil_elections`: the store (`doctrine` or `memory`), the connection, the
  policy or the configured managers, scope managers and scrutineers, the member kind, the candidacies an election holds
  at most, the decoration of the policy of phil/poll-bundle and the stand-in of an erased member.
- Elections of a scope filling 1 to 20 seats, created as drafts, revised and rescheduled until their nominations open,
  announced, cancelled with a public reason, deleted while a draft, announced or over; a schedule of four UTC instants
  over a year at most, with a primary if need be.
- `ElectionCycle`, which moves the elections through their phases — nominations, questionnaire, primary, ballot,
  count — once even with two workers, the most overdue first; the command `phil:elections:advance`, which runs it from
  a schedule.
- The primary, held when more candidates stand than its finalists: a poll of phil/poll-bundle where the members
  approve the candidates they want on the ballot; the finalists approved most stay, with all those tied for the last
  place, and the others are eliminated in the same write that opens the ballot; its count is everyone's once it
  closes.
- Candidacies submitted under a name with a statement, revised, answering up to ten questions, withdrawn, disqualified
  with a public reason; a member who stood neither manages nor scrutinizes the election.
- The ballot as a poll of phil/poll-bundle: ranked, counted by the single transferable vote of Meek over the seats,
  anonymous with a receipt by default, closing by itself, the candidates in an order drawn by lot; acclamation when no
  more candidates stand than seats.
- `Ballots`, which casts, changes and withdraws ballots, with the participation; `ElectionPages`, which reads the
  elections, the candidacies, the ballot, the count — for the scrutineers once the ballot closes, for everyone once
  published — and the result.
- `ElectionPollPolicy`, the decorator of the policy of phil/poll-bundle: the poll of an election is managed by the
  election alone.
- The journal of each election: every decision of its managers, its scrutineers and its schedule, written with the
  election, with its candidacy and its public reason; the members who decided shown to the managers and the
  scrutineers only.
- Every write conditional on the revision of the election read, `ElectionChanged` otherwise; PSR-14 events carrying
  identifiers only.
- The Doctrine DBAL store, its three tables added to the schema the ORM generates, and a memory store; the contract tests
  of a store.
- `ElectionMaintenance::forget()`, which gives the elections, the candidacies and the decisions of an erased member to
  the stand-in.
- Unit and integration tests, a fuzz target of the values typed, and the documentation in `doc/` with its French mirror.
- The Flex recipe in `recipe/0.1`: the bundle registered and `config/packages/phil_elections.yaml`, its managers and
  scrutineers commented.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.

### Security

- Requires `phil/poll-bundle` 0.4.3-alpha or later, its latest security release.
