# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/route-access-check` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## 0.3.1-alpha - 2026-12-16

### Security

- Requires `symfony/http-foundation` and `symfony/routing` 8.2.2: the security releases of Symfony of 2026-12-16 fix the
  advisories on the earlier versions, which are no longer accepted. The advisories fixed: `symfony/http-foundation`
  `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high), `CVE-2026-149601`, `CVE-2026-149602`,
  `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`; `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` and
  `CVE-2026-149621`.

## 0.3.0-alpha - 2026-12-11

### Added

- `ProductionReview`: what a production deployment exposes beyond its access rules — the debug mode, the profiler and
  its routes, the source maps of the public directory, the routes of an API documentation, a `trusted_proxies` range of
  every address —, reported among the configuration warnings. `ProductionSettings` holds what it reads; the
  [production review](doc/production.md) lists each warning.
- `RouteCollectionReview`: a review of the application given its routes, passed to `RouteAccessChecker` as its fourth
  argument, `reviews`; its warnings follow those of the detectors.

### Changed

- Requires symfony/http-foundation 8.2.1, whose request matchers no longer let a `$` match before a trailing newline:
  `^/admin$` stops matching `/admin` followed by a newline, as the router already did. A test keeps that reading.

## 0.2.0-alpha - 2026-12-08

### Added

- A warning when a security configuration is given and `access_control` does not end with a default deny: an entry
  every request matches, on `^/`, that requires a role or an expression. `SecurityConfigDetector::NO_DEFAULT_DENY`,
  `SecurityMap::deniesByDefault()`, `RequestConstraints::matchesEveryRequest()`, and the `ConfigurationReview`
  contract, whose warnings `Report::$configurationWarnings` holds and every format writes; the JSON report writes them
  as `configurationWarnings`. The [access rules](doc/access-rules.md#the-default-deny) recommend the entry.

## 0.1.1-alpha - 2026-11-20

A vote on an argument Symfony 8.2 validates before the vote needs a check before it.

### Added

- `AccessRule::$validatedSubject`: the argument of the action an `#[IsGranted]` votes on, when `#[MapRequestPayload]`,
  `#[MapQueryString]` or `#[MapUploadedFile]` maps it from the request; `SecurityAttributeDetector::MAPPED_ARGUMENTS`.
  The JSON report writes it beside `ruleId`.
- A route whose check votes on such an argument, with no check of the configuration and no attribute without a
  validated subject before it, is a conflict: since Symfony 8.2 the argument is validated before the vote, and a
  visitor who is not signed in would read the validation errors.

## 0.1.0-alpha - 2026-11-11

### Added

- `#[PublicRoute(reason: …)]`: a controller or an action public on purpose, its reason trimmed, required and at most
  500 characters.
- `RouteReader`, `AnalysedRoute`, `RouteSample` and `ControllerLocator`: each route read with its method labels —
  `HEAD` beside `GET`, the usual methods and `*` for a route without methods —, its controller and the attributes of
  its class and action read by name, and sample paths and hosts its requirements accept: each literal of an
  alternation, the default and another value, at most sixteen combinations, inexact when a value may be missed.
- `AccessRule`, `AccessEffect` and `RuleScope`: a rule's source, effect — protected, public, unsecured, unchecked or
  conditional —, scope, description, methods and declared identifier.
- `AccessRuleDetector` and three detectors: `SecurityAttributeDetector` (`#[IsGranted]` and attributes with its
  arguments, its `methods`, `PUBLIC_ACCESS`), `PublicRouteDetector` (the attribute and the `public` route option),
  `SecurityConfigDetector` (the firewalls and `access_control` entries of a `SecurityMap`, matched with the request
  matchers of symfony/http-foundation, the first match per method label on each sample, the least guarded sample deciding, client addresses,
  ports and matcher services conditional).
- `SecurityMap`, `Firewall`, `AccessControlEntry` and `RequestConstraints`: the security configuration read from plain
  arrays, validated, at most 10,000 rules, each regular expression checked.
- `RuleInventory`: the declared rules no route reaches, reported as `UnusedRule`.
- `IgnoreList`: the routes left aside by name or path prefix, the profiler, toolbar and error previews by default.
- `RouteAccessChecker`, `Report`, `RouteVerdict` and `RouteStatus`: a verdict per route — protected, public, mixed,
  uncovered, conflict or ignored —, the uncovered methods and the conflicts; inexact samples reported as
  warnings.
- `Baseline`: the tolerated failures by route name, as a versioned JSON document of at most 5 MB, sorted, its stale
  entries reported.
- `ReportFormatter` and four formats: `TextFormatter`, `JsonFormatter`, `GitHubFormatter` (workflow commands on the
  controller's file and line) and `JunitFormatter`.
- `RouteAccessCheckException`, implemented by `InvalidBaseline`, `InvalidSecurityMap` and `InvalidConfiguration`.
- The fuzz target of the baseline reader, and the benchmark of a check of 2,000 routes and of its JSON report.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
