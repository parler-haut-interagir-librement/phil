# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/bot-detection-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.3-alpha.

### Changed

- The development requirements accept `phil/rate-limit-bundle` 0.4, the minor version its main branch opens, as well as
  0.3.3.

## 0.1.2-alpha - 2026-12-11

### Added

- `Infrastructure\Abuse\AbuseReportingCounter`, a `RobotVerdictCounter` that wraps another and reports each robot
  verdict to the common channel of abuse of phil/rate-limit-bundle as `bot_detection.robot_verdict`, its kind alone,
  without the request: no address and no route.

### Changed

- The Node tests resolve `@hotwired/stimulus` to their stub with a synchronous hook given to `module.registerHooks()`,
  on the loading thread, instead of `module.register()`, which Node deprecates (DEP0205).
- Reporting to the common channel of abuse needs `phil/rate-limit-bundle` 0.3, the first version with `AbuseReporter`.

## 0.1.1-alpha - 2026-11-17

Documentation only.

### Changed

- The README, in English and in French, says what the package does, without the wording of its first drafts.
- `CONTRIBUTING.md` says what the package does and how to work on it, without the wording of its first drafts.
- The header of `assets/src/detectors.js` and the page on browser signals describe the detectors without that wording.

## 0.1.0-alpha - 2026-11-11

### Added

- `Domain\Verdict\Verdict`.
- `Domain\Friction\Friction`, `Domain\Friction\FrictionPolicy`.
- `Domain\Counter\RobotVerdictCounter` (port, implemented by the application).
- `Application\VerdictHandler`.
- The browser detectors (`assets/src/detectors.js`) and the Stimulus controller `verdict`, which writes `human` or
  `robot` on the root element and into its field; tested under Node's test runner (`tests/js`).
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
