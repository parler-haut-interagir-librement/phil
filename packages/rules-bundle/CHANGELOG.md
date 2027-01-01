# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/rules-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.0-alpha.

### Changed

- **Breaking**: the first revision of a rule is a random number instead of 1, so that a form opened on a removed rule no
  longer overwrites or removes the one defined again under its name. Pass the revision you read, never a literal 1. No
  migration. A store of your own keeps the revision the added rule holds; with Doctrine, a version column takes its
  default on an insertion, and the revision is written after it.

## 0.1.1-alpha - 2026-12-18

### Security

- Refuses `symfony/security-core` before 8.2.2 when installed: the package runs it when the application has it, and the
  security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted.
  The advisories fixed: `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` and `CVE-2026-149627`.

## 0.1.0-alpha - 2026-11-29

### Added

- `PhilRulesBundle` and its configuration `phil_rules`: the scopes, the generic comparisons in every scope or none, the
  limits of every rule, the Doctrine storage, the compiled rules kept per request; values outside their bounds refused.
- `RuleScopes`: the declared scopes, each with its registry of condition types, a rule read against its scope, the
  types of a scope described for a builder, the canonical JSON form of a rule and its fingerprint.
- `#[AsConditionType]` and the tag `phil_rules.condition_type`: a condition type in the scopes named, or in every scope;
  a tag naming an undeclared scope stops the compilation.
- `NamedRule` and its Doctrine mapping: a rule kept under a stable ASCII name in one scope, with an optional label, its
  canonical definition, its fingerprint and a revision raised on each change.
- `RuleBook`: rules defined, revised and removed at the revision the editor read, `StaleRule` otherwise; a name kept in
  its scope; storing what is stored changes nothing; rules read and compiled once per request, the oldest forgotten
  past the capacity, all of them reset between requests of a worker; a stored rule its scope no longer accepts thrown
  as `BrokenRule`, never evaluated.
- `DoctrineNamedRuleRepository`: changes written at the revision read, through the version column on a save and the
  query of a removal; a name taken first refused; pages in order of name.
- The events `RuleDefined` and `RuleRemoved`, with identifiers only.
- `FactProviderInterface`, autoconfigured, and `ScopeFacts`: the facts of every provider joined with the caller's, a
  fact given twice refused.
- `RuleVoter`: the attribute `rule:<name>` of Symfony Security, on any subject, refusing an unknown, broken or failing
  rule without throwing, with the rule name and the reason codes of the deciding leaves.
- The commands `phil:rules:lint`, `phil:rules:list` and `phil:rules:types`.
- The documentation in `doc/`, one file per topic, indexed by the README; `CONTRIBUTING.md`, `SECURITY.md` and
  `CODE_OF_CONDUCT.md`, each with its French twin beside it.
