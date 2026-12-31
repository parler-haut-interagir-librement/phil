# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/matchmaking-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.1-alpha.

### Security

- Requires `phil/guardian-consent` 0.2.0-alpha: a refusal closes the older links that ask the same feature.
  Earlier versions are no longer accepted.

## 0.2.0-alpha - 2026-12-26

### Security

- Requires `phil/listings` 0.2: with `moderation: before_publication`, a search edited once expired goes back to the
  moderators. With 0.1, which is no longer accepted, extending it showed the new text without a moderator reading it.
- A response, a search or an exchange of contacts given an identifier already taken no longer replaces the one that has
  it, even another member's, two requests at the same instant included. `Matchmaking::respond()` throws
  `ResponseRefused` with `identifier_taken`; `Matchmaking::draft()` and `ContactCards::exchange()` throw the new
  `IdentifierTaken`.

### Changed

- **Breaking:** `PartnerListings` and `ContactExchanges` gain `add()`, as `ResponseStore` of `phil/listings` does: it
  writes a new entry unless its identifier is taken, in one step, and answers whether it did. Add it to your stores when
  `store` is `service`; the `doctrine` and `memory` stores have it, and no table changes.
- The development requirements name `phil/bench`, which runs the benchmarks.

### Fixed

- Two scans of the same pair at the same instant give back the same exchange, and `ContactsExchanged` is dispatched
  once.

## 0.1.2-alpha - 2026-12-22

### Fixed

- A contact code lasts the time set around a change of time, when the clock runs in a timezone that has one: it was an
  hour off.

## 0.1.1-alpha - 2026-12-16

### Security

- Requires `symfony/http-foundation` 8.2.2: the security releases of Symfony of 2026-12-16 fix the advisories on the
  earlier versions, which are no longer accepted. The advisories fixed: `symfony/http-foundation` `CVE-2026-149603`
  (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`,
  `CVE-2026-151222` and `CVE-2026-150267`.
- Requires `phil/guardian-consent` 0.1.3-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.0-alpha - 2026-12-11

### Added

- `Matchmaking`, the service: `draft()`, `submit()`, `edit()`, `extend()` and `close()` a search for partners as one
  kind of `phil/listings` listing; `search()` finds the visible ones whose criteria meet the wanted ones and whose
  place the searcher admits, newest first, never the searcher's own, a blocked author's, or one whose minimum age the
  searcher does not meet, 1 000 listings read and 100 shown at most; `respond()`, `accept()`, `decline()` and
  `withdraw()`; `sweep()` expires the searches past their expiry, reminds each author once before, and lets lapse the
  applications past their deadline, 1 000 of each read at most.
- Acceptance modes: `AcceptanceMode::Instant` introduces the members as soon as a response is sent,
  `AcceptanceMode::Application` waits for the author until a deadline (`MatchmakingTerms`, 7 days by default); the
  author picks the mode when drafting or editing, the site sets the default. `acceptanceOf()` reads it.
- `decline()` takes a `DeclineReason` from a closed list; `declineReason()` gives it to the candidate alone. A lapsed
  application is declined with `DeclineReason::NoAnswer`, which no author picks. The event `ResponseDeclined`.
- `ResponseRecord`, what matchmaking keeps of each response: author, deadline, decision, decline reason, attendance.
- Attendance for the organizer only: `noteAttendance()` with `Attendance` (came, excused, absent) for an introduced
  partner, `attendance()` read by the author alone.
- Response time on activation: `responseTimeOf()` gives a `ResponseTime`, the median of the author's latest 20
  decisions (3 at least), when the site gives `ResponseTimeOptIns` and the author opted in.
- `searchWidening()` with `WideningSearch` and `WideningStep`: up to five queries, each run once the searcher has
  waited its minutes, every listing once, as `WidenedMatch` with the step that found it.
- Introductions with mutual consent: `Introduction`, and the events `PartnersIntroduced` and `IntroductionEnded`,
  identifiers only.
- `PartnerQuery`, `PlacePreference` (online, near an area, near an area or online, areas compared case-folded),
  `PartnerMatch` (the area without the exact place, never the author) and `SweepResult`.
- `Participation`, asked before every step: `GuardianConsentParticipation`, a minor once a guardian consented through
  `phil/guardian-consent`, asked again at the introduction; `AdultsOnlyParticipation`, a member of known age at least
  the adult age.
- `ContactCards`: contacts exchanged by QR code. `offer()` gives a `ContactCode` (15 minutes by default) for the
  member, written by `ContactCodeSigner` as the address of the page `contact_url` signed by Symfony's `UriSigner`
  under a key derived from `contact_secret`, in one spelling only; `exchange()` checks it, both members' participation and blocks, and keeps one `ContactExchange` per
  pair; `mayShowContact()`, `annotate()` with a note only its author reads, `forget()` for both, `exchangesOf()`. The
  event `ContactsExchanged`; the port `ContactExchanges`.
- `PartnerListings` (listings and acceptance modes) and `ResponseRecords` (the records of the responses), apart;
  `InMemoryPartnerListings` keeps both, with `InMemoryResponses` and `InMemoryContactExchanges`, for tests.
- The `doctrine` store: `DbalPartnerListings`, `DbalResponseRecords`, `DbalResponses` and `DbalContactExchanges` in
  four tables of `MatchmakingTables` under a prefix, on any platform Doctrine DBAL supports, keys compared byte by
  byte on MySQL; `MatchmakingSchemaListener` adds them to the schema of the ORM's migrations; a row the bundle did not
  write is refused with `StoredRowUnreadable`.
- The event `ListingExpiresSoon` and the command `phil:matchmaking:sweep`.
- The exceptions `MatchmakingException`, `ParticipationRefused`, `UnknownListing`, `UnknownResponse`,
  `UnknownExchange`, `ExchangeRefused`, `InvalidContactCode`, `InvalidQuery` and `StoredRowUnreadable`.
- `PhilMatchmakingBundle`: the configuration `phil_matchmaking` (kind, store, connection and table prefix, the bounds
  of the kind, participation, guardian feature, adult age, default acceptance, answer days, response time, contact
  secret, contact address and code lifetime),
  checked when the container is built, and its services.
- The fuzz targets `matchmaking-query` and `matchmaking-contact-code`, and the benchmark `MatchmakingBench`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
