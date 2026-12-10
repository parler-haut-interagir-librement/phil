# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/easy-read` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.1-alpha.

### Changed

- `Rule\PassiveVoice` is left out of the default rules of `Checker`: it finds the French verbs of motion that take
  "être", such as "il est parti". An application that wants it adds it to its own list of rules.
- The fuzz target `easy-read-check` runs the passive voice beside the default rules.

## 0.1.0-alpha - 2026-12-09

### Added

- `EasyRead`, the service: `fingerprint()`, `draft()`, `revise()`, `check()`, `submit()`, `review()`, `withdraw()`,
  `version()`, `versionsOf()`, `current()`, `exportOf()`, `forgetContent()` and `forgetMember()`; 1 to 20 approvals
  of readers for an easy-read version, reads of 1 to 1 000.
- `Level`: plain language, after ISO 24495-1:2023 and CAN-ASC-3.1:2025, and easy read, after the easy-to-read rules of
  Inclusion Europe; `requiresPanel()`.
- `Status`: draft, in review, validated, superseded and withdrawn; `isClosed()`.
- `Audience`, the readers a version is written for and 1 to 20 barriers between them and the source, required by every
  version.
- `Version`, a version kept: its identifier, a ULID, its content item, level, locale, audience, text, the fingerprint
  of the source it was written from, its author, reviser and disclosure, its status and moments, its justifications,
  reviews and withdrawal; `isAssisted()`, `isWrittenFrom()`, `mayCarryEasyReadLogo()`, `approvals()`, `isWrittenBy()`,
  `involves()`, `with()`, `withoutMember()`, `toArray()`.
- `Review` and `ReviewerRole`: an editor's review or a reader's, with its approval and comment.
- `ContentRef`, a content item of the application by type and identifier, never copied.
- `Checker`, which runs measurable rules rather than one readability score, and takes the application's own rules;
  `Report`, its findings, at most 1 000, and the measures of the text; `Finding`, with its place and excerpt.
- `Document` and `Sentence`: paragraphs separated by a blank line, each line read on its own, sentences and words.
- `Contract\RuleInterface` and the rules `Rule\SentenceLength`, `Rule\ParagraphLength`, `Rule\LongWords`,
  `Rule\PassiveVoice`, `Rule\Capitals`, `Rule\NumbersAsWords` and `Rule\SpecialCharacters`, with `Rule\Limits` by
  level; the passive voice and numbers in words read French and English.
- `Text` and `Identifier`, the checks of lines, bodies, members, versions, locales and fingerprints.
- `Contract\EasyReadStoreInterface` and `InMemoryEasyReadStore`.
- The events `VersionDrafted`, `VersionValidated` and `VersionWithdrawn`, with identifiers only.
- The exceptions `InvalidVersion`, `VersionNotFound`, `ChecksNotPassed`, `NotAllowed` and `WrongStatus`, under
  `Exception\EasyReadExceptionInterface`.
- The fuzz target `easy-read-check` and the benchmark `EasyReadBench`.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
