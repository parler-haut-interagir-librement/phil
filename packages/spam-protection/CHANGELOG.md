# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/spam-protection` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.1-alpha.

### Changed

- The documentation says that an address written twice counts as two links.

## 0.2.0-alpha - 2026-12-08

### Added

- `TokenCodec` takes an ordered list of secrets, `new TokenCodec($secret, ...$previous)`: the first signs, every one
  reads, so that a rotation keeps the forms already rendered. Eight secrets at most (`TokenCodec::MAX_SECRETS`), each
  of at least 16 bytes (`TokenCodec::MIN_SECRET_LENGTH`) and given once; `decode()` tries every one, in a time that
  does not tell which signed the token.

## 0.1.2-alpha - 2026-12-01

### Security

- `TokenCodec` signs under a key that HKDF-SHA256 derives from the secret with the label
  `TokenCodec::KEY_USAGE` (`phil_spam_protection.submission_token`), no longer under the secret itself: a signature
  made for another use of the application's secret never reads as a token. A token issued before the update is
  refused, as a forged one is.

## 0.1.1-alpha - 2026-11-17

Documentation only.

### Changed

- `CONTRIBUTING.md` says what the package does and how to work on it, without the wording of its first drafts.

## 0.1.0-alpha - 2026-11-11

### Added

- `Inspection\Signal` and `Inspection\Inspection`.
- `Token\SubmissionToken` and `Token\TokenCodec`; the caller compares the token's scope.
- `Timing\TimingPolicy` and `Proof\ProofOfWork`.
- `Content\ContentRules`, which raises `Signal::Malformed` for a text that is not valid UTF-8 and reads it with each
  bad sequence replaced, rather than throwing; bounds the text it reads (`maximumLength`, 20,000 characters by
  default) and raises `Signal::TooLong` beyond it; counts an `https://www.` address as one link, and each of several
  addresses glued together by a comma or a quote; and matches a forbidden term of several words, or with punctuation
  between its words, as those words in a row.
- The documentation in `doc/`, one file per topic, indexed by the README, whose quick start handles a missing or
  forged token, compares the token's scope and checks the proof.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
