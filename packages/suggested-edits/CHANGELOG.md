# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/suggested-edits` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## 0.1.1-alpha - 2026-12-16

### Changed

- Requires `phil/text-diff` 0.3, the minor version published on 2026-12-15, and no earlier one.

## 0.1.0-alpha - 2026-12-08

### Added

- `SuggestedEdits`: `submit()` with a mandatory summary and no default policy, `review()` against the current text,
  `accept()` whole or change by change, `reject()` with a reason, `withdraw()` by the author alone, `queueOf()` read by
  pages of 200 and filtered by the policy, never the member's own, and `erase()`; a member never reviews their own
  suggestion, and the refusals come in a fixed order: the author, a suggestion already decided, the policy.
- `Merger` and `Review`: the three-way merge, token by token, of the base with the proposed and the current texts; a
  change applies when it shares no token with a change of the content and touches no insertion, edge included; its place
  in the current text in characters and in bytes; the second comparison spared when the content did not change.
- `Suggestion`, `SuggestionStatus`, `Target` (a subject and an optional UJO block), `SuggestedChange`, `Acceptance` with
  the co-author to credit, `Limits` (texts of 64 KiB, 20 waiting per target, 50 per member, 1 000 edits per comparison)
  and `Identifier`; ULID identifiers.
- `Contract\SuggestionPolicyInterface`, `Contract\SuggestionStoreInterface` and `InMemorySuggestionStore`; the store's
  `decide()` writes a decision only while the suggestion still waits, so that of an acceptance and a refusal taken at
  once, or of two acceptances, the second is refused before its event and its text is never merged.
- `Event\SuggestionSubmitted`, `SuggestionAccepted`, `SuggestionRejected` and `SuggestionWithdrawn`, identifiers only.
- `Exception\SuggestedEditsExceptionInterface`, `InvalidSuggestion`, `SuggestionRefused`, `LimitReached`,
  `ChangeNotApplicable` and `UnknownSuggestion`.
- The fuzz target `merge` and the benchmark `SuggestedEditsBench`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
