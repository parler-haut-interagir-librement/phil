# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/verification-marks` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## 0.1.0-alpha - 2026-12-09

### Added

- `VerificationMarks`, the service: `confirmLink()`, `startDomainProof()`, `confirmDomain()`, `grant()`,
  `recognizeMember()`, `declareAutomated()`, `revoke()`, `recheckLink()`, `recheckDomain()`, `domainProofOf()`,
  `dueForRecheck()`, `mark()`, `marksOf()`, `historyOf()`, `has()`, `isAutomated()`, `subjectsWith()`, `exportOf()`,
  `forgetSubject()` and `forgetMember()`; fifty standing marks per account, reads of 1 to 1 000.
- `Kind`: link, domain, granted, membership and automated; `isProven()` for the kinds the library checks again.
- `Mark`, a mark kept: its identifier, a ULID, its account, kind, claim, issuer, the moments it was issued and last
  checked, its proof, and, once revoked, when, by whom and why; `isStanding()`, `checked()`, `revoked()`,
  `withoutMember()`, `toArray()`.
- `SubjectRef`, an account of the application by type and identifier, never copied; `fromKey()`, `key()`, `equals()`.
- `RelMeReader`, the `rel="me"` link back found in a page by the HTML parser of PHP, relative links resolved against the
  page, the first megabyte and the first hundred links marked `me` read.
- `WebAddress`, the compared form of a web address, read by the WHATWG parser: absolute `http` or `https`, without its
  fragment or the slash that ends its path.
- `DomainName`, a domain in its ASCII form; addresses, ports, IP addresses and names without a dot refused.
- `DomainProof`, the TXT record `_<name>.<domain>` or the file `/.well-known/<name>.txt` holding `<name>=<token>`, and
  `DomainChallenge`, a proof waiting seven days for the account to publish it.
- `Text`, the statements and reasons: one line of 1 to 200 characters; a statement that says only "verified",
  "official" or "certified" is refused.
- `Contract\VerifierPolicyInterface`, who may grant, declare a robot, speak for an organization, and revoke; and
  `NamedVerifiers`, the default, from lists of members.
- `Contract\VerificationMarksStoreInterface` and `InMemoryVerificationMarksStore`.
- `Identifier`, the checks of members, account identifiers and mark identifiers.
- The events `MarkIssued` and `MarkRevoked`, with identifiers only.
- The exceptions `InvalidMark`, `MarkNotFound`, `ProofNotFound`, `ChallengeNotFound`, `NotAllowed` and
  `MarkLimitReached`, under `Exception\VerificationMarksExceptionInterface`.
- The fuzz targets `verification-rel-me` and `verification-domain-proof`, and the benchmark `VerificationMarksBench`.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
