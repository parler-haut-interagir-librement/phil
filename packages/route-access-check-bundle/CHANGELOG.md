# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/route-access-check-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## 0.3.1-alpha - 2026-12-16

### Security

- Requires `symfony/http-foundation` and `symfony/routing` 8.2.2: the security releases of Symfony of 2026-12-16 fix the
  advisories on the earlier versions, which are no longer accepted. The advisories fixed: `symfony/http-foundation`
  `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high), `CVE-2026-149601`, `CVE-2026-149602`,
  `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`; `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` and
  `CVE-2026-149621`.
- Requires `phil/route-access-check` 0.3.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.3.0-alpha - 2026-12-11

### Changed

- Accepts `phil/route-access-check` 0.3.0-alpha, released the same day, as well as 0.2.

### Added

- The production review of phil/route-access-check in the environments of `production.environments`, `prod` by
  default and among those of `environments`: the debug mode, the profiler and its routes, the source maps of
  `production.public_directory`, the routes of `production.api_documentation_paths`, a `trusted_proxies` range of every
  address. `ProductionReviewPass` reads the profiler and the trusted proxies, `ProductionSettingsFactory` builds the
  settings when the command runs.
- The reviews of the application, implementing `RouteCollectionReview`, are tagged `phil_route_access_check.review`
  by autoconfiguration; `PhilRouteAccessCheckBundle::REVIEW_TAG`.

## 0.2.0-alpha - 2026-12-08

### Changed

- `--strict` also fails on an `access_control` without a default deny, which phil/route-access-check reports among
  the warnings.
- Requires `phil/route-access-check` 0.2.0-alpha, released beside this version; earlier versions are no longer accepted.

## 0.1.0-alpha - 2026-11-11

### Added

- `PhilRouteAccessCheckBundle` and the `phil_route_access_check` configuration: the environments in which the check
  is registered (`dev` and `test` by default, nothing in the others), the baseline file, the public route option, the
  attribute classes read as checks, and the ignored route names and paths.
- `SecurityMapPass`: the firewalls and `access_control` entries read from the firewall map, the firewall
  configurations and the access map SecurityBundle builds, their request matchers read back into plain values and any
  other matcher kept as its service id; the classes of the controller services whose id is not their class.
- `CheckRouteAccessCommand`, `phil:route-access:check`: the formats `text`, `json`, `github` and `junit`, `--baseline`,
  `--generate-baseline`, `--only-problems` and `--strict`; exit code 1 on an untolerated failure, 2 on an unknown
  format or an unreadable baseline.
- The services of the check, the detectors tagged `phil_route_access_check.detector` and the formats tagged
  `phil_route_access_check.formatter`, both by autoconfiguration.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
