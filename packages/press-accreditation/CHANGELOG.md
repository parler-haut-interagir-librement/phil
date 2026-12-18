# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/press-accreditation` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

### Changed

- Accepts `phil/url` 0.2, the minor version its main branch opens, as well as 0.1.6.
- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.1.6 and 0.2.

## 0.1.0-alpha - 2026-12-15

### Added

- `PressDesk`: the policy, requests, badges and coverage of an event, always valid — one request per person, each
  badge held once and issued, each link of coverage once —; 2 000 requests and 2 000 pieces of coverage at most.
- `AccreditationRequest` and `Step`: a person named by the application's opaque id and by the name for their badge,
  their outlet, role and media, links to their published work read by phil/url; an audit trail whose every step
  follows the one before it, names its reviewer when it is a decision and its reason when it refuses or withdraws.
- The decisions: approval with the next badge number, never given twice; refusal and withdrawal with a `Reason` from
  a closed list; cancellation by the applicant, final. The links are dropped at the decision.
- The appeal: once, after the last day to ask too, with the links again, decided by another reviewer; a withdrawal
  appealed then approved gives the badge back.
- `AccreditationPolicy`: the roles accredited, the links asked (0 to 5, one by default), the last day to ask and the
  places of each role; links to public work, never an identity document (Loi 25).
- `Role`, `Medium`, `Status` and `Reason`, written by their values.
- The review queue, the longest waiting first; the badges and the list at the door (`View\Badge`): number, name,
  outlet, role, nothing more; `hasAccess()` for the press kit; the counts by status.
- `Coverage`: what an accredited outlet published, under the outlet, never the person.
- The purge after the event (`isDueForPurge()`, 30 days by default, and `purged()`, which keeps the coverage), the
  export (`request()`) and the erasure (`withoutRequest()`, safe to run again).
- `PressDeskJson`: the stored form of a desk, strict, each error with its place; 32 MiB at most, refused before it is
  read.
- `PressAccreditationException`, `InvalidAccreditation`, which names the place, `RefusedTransition` and
  `UnknownApplicant`.
- The fuzz target `press-desk-json`.

- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
