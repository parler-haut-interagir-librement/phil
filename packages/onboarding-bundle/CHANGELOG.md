# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/onboarding-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.3.1-alpha.

### Fixed

- The answer to a change, JSON or a redirect according to `Accept`, carries `Vary: Accept`, so that a cache keeps the
  two forms apart.

## 0.3.0-alpha - 2026-12-26

### Changed

- **Break.** The bundle requires `phil/ux-kit-bundle` 0.11, whose bundle is to be registered, and names the recipes with
  its `phil_ux_kit()`. The option `phil_onboarding.kit_subdirectory`, the class `KitComponents` and
  `phil_onboarding_kit()` are gone: write `phil_ux_kit.components.subdirectory` in place of the option, and
  `phil_ux_kit()` in place of `phil_onboarding_kit()` in a template that replaces one of the bundle.
- The recipes the templates call are declared in `composer.json`: the kit logs those the application has not installed,
  with the commands that install them.
- The development requirements accept `phil/privacy-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.
- The development requirements name `phil/bench`, which runs the benchmarks.

## 0.2.6-alpha - 2026-12-22

### Changed

- The development requirements take `phil/settings-bundle` 0.4, the minor version published on 2026-12-18, and no
  earlier one.
- The buttons of the checklist and of the tour take the default variant of the new `Button` of `phil/ux-kit-bundle`,
  `primary`, which writes neither `data-variant` nor `data-size`.

### Security

- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.

## 0.2.5-alpha - 2026-12-18

### Changed

- The development requirements take `phil/ux-kit-bundle`, the new name of `phil/ux-kit`, which the suggestions name too.

### Fixed

- The guided tour gives the translator the placeholders of its progress, `%current%` and `%total%`, as themselves: the
  Stimulus controller fills them at each step, and Symfony Language Tools no longer reports a message whose
  placeholders do not match.

### Security

- Refuses `symfony/routing` and `symfony/security-core` before 8.2.2 when installed: the package runs them when the
  application has them, and the security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` and
  `CVE-2026-149621`; `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` and `CVE-2026-149627`.

## 0.2.4-alpha - 2026-12-16

### Changed

- The development requirements accept `phil/settings-bundle` 0.3, the minor version its main branch opens, as well as
  0.2.
- The development requirements take `phil/privacy-bundle` 0.6, the minor version published on 2026-12-11, and no earlier
  one.

### Security

- Requires `symfony/http-foundation` 8.2.2: the security releases of Symfony of 2026-12-16 fix the advisories on the
  earlier versions, which are no longer accepted. The advisories fixed: `symfony/http-foundation` `CVE-2026-149603`
  (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`,
  `CVE-2026-151222` and `CVE-2026-150267`.

## 0.2.3-alpha - 2026-12-11

### Security

- Requires Symfony UX 3.9 (`symfony/ux-twig-component`), for its hardening of the requests the components answer;
  earlier versions are no longer accepted.

## 0.2.2-alpha - 2026-12-08

### Fixed

- The start, update, end and dismissal moments of a progress are stored in UTC (`datetime_utc_immutable`) and read back
  as the same instant: with `datetime_immutable` the wall time was kept and reread in the default timezone of PHP, so a
  moment taken in UTC came back hours off wherever that timezone is not UTC. The column stays a `DATETIME`; rows written
  before, by an application whose timezone is not UTC, hold its local time and are now read as UTC.

### Changed

- The development requirements accept `phil/privacy-bundle` 0.4, the minor version of its main branch and no earlier
  one, so that the package installs on its own beside that bundle.
- The development requirements take `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on
  2026-11-24.

## 0.2.1-alpha - 2026-11-24

### Changed

- The Node tests resolve `@hotwired/stimulus` to their stub with a synchronous hook given to `module.registerHooks()`,
  on the loading thread, instead of `module.register()`, which Node deprecates (DEP0205).
- The development requirements accept `phil/privacy-bundle` 0.3 and `phil/settings-bundle` 0.2, the minor versions of
  their main branches and no earlier one, so that the package installs on its own beside those bundles.
- Requires the latest minor of each dependency (`doctrine/orm` 3.8, `doctrine/dbal` 4.6, `symfony/service-contracts`
  3.8), and of each development requirement (`doctrine/doctrine-bundle` 3.4, `twig/twig` 3.31,
  `symfony/ux-twig-component` 3.8, `symfony/dom-crawler` 8.2, …).

## 0.2.0-alpha - 2026-11-18

The user and the flow of a progress compare byte by byte on MySQL and MariaDB. See
[Upgrading from 0.1](doc/installation.md#upgrading-from-01).

### Added

- `Infrastructure\Doctrine\BinaryKeysListener`, on the ORM's `loadClassMetadata` event, and its `FIELDS`: the fields of
  the bundle's entities that compare byte by byte on MySQL and MariaDB.

### Changed

- On MySQL and MariaDB, `user_identifier` and `flow` of `phil_onboarding_progress` take the `utf8mb4` character set
  and the `utf8mb4_bin` collation in the schema the ORM generates, through
  `Infrastructure\Doctrine\BinaryKeysListener`, registered with the Doctrine store. PostgreSQL and SQLite keep their
  default, which compares bytes already.

### Security

- Under the default case-insensitive collation of MySQL and MariaDB, the user `ann` read, resumed and dismissed the
  onboarding progress of `Ann`, and the primary key refused the first progress of the one who came second.

## 0.1.0-alpha - 2026-11-14

### Added

- `PhilOnboardingBundle`, configured under `phil_onboarding`: the store (`doctrine` or `memory`), the entity manager,
  the current user, the tour preference, the grants of the answers, the subdirectory of the kit's recipes and the
  flows; the Doctrine mapping, the stateless CSRF token, the assets and
  the setting `onboarding.tours` of `phil/settings-bundle` prepended.
- `FlowDefinition` and `StepDefinition`: one to a hundred steps, each with its identifier, the translation keys of
  its title and description, its route and its parameters, the CSS selector of its target, its `Completion` — manual,
  event, checker or question —, whether it may be skipped, and its place `before` or `after` other steps, kept by `Ordering`.
- `Question` and `Choice`: two to twenty choices, one or several picked, each granting up to twenty roles and twenty
  subscriptions named as the application names them; `InvalidAnswer` for an answer the question cannot take.
- `AsOnboardingFlow` and `AsOnboardingStep`, the declarations of attributes, a question among them; a checker that
  declares its own step checks it.
- `FlowCatalog`, built from the configuration and the attributes, checked when the container is compiled: an
  identifier malformed, a step twice, a flow missing, a checker that is not one, an order in a circle, a choice that
  grants something without an `AnswerGrants` of the application stop it.
- `Progress`, the entity of where a user stands in a flow, keyed by user identifier and flow, with each step's
  `StepState` and time, the start, the finish and the dismissal, to the second in UTC; `ProgressRepository`, with
  Doctrine and in-memory stores, and `ProgressNotSaved` for a progress kept first by another request.
- `Onboarding`: `progress()`, which asks the checkers, `complete()`, `markDone()`, `answer()`, which hands the grants
  of the choices to the application before it records the step, `skip()`, `dismiss()`, `reset()` and `forget()`;
  `FlowProgress` and `StepProgress`; `Answer`.
- The ports `CurrentUser`, with `SecurityCurrentUser`; `StepChecker`; `AnswerGrants`, with `NoAnswerGrants`, through
  which the application grants roles and subscriptions the bundle never writes; `TourPreference`, with `AlwaysTours` and
  `SettingsTourPreference`; `NamesOnboardingUser`, for an event that names its user.
- `EventCompletion`, the listener of the events that complete steps.
- `OnboardingPrivacy`: a user's progress in the export and the erasure of `phil/privacy-bundle`.
- The events `StepCompleted`, `QuestionAnswered`, `StepSkipped`, `FlowFinished`, `FlowDismissed` and `FlowReset`,
  made of identifiers.
- `OnboardingController` and `config/routes.php`: tick, answer, skip, dismiss and reset, checked by `OnboardingRequest`
  against the stateless CSRF token `phil_onboarding`, answered in JSON or by a redirection.
- `OnboardingView`, the Twig functions `onboarding_progress()`, `onboarding_checklist()`, `onboarding_tour()` and
  `phil_onboarding_kit()`, and the components `PhilOnboarding:Checklist` and `PhilOnboarding:Tour`, whose buttons are
  the recipe `Button` of the kit, named by `KitComponents` and `KitSubdirectoryPass` after the components
  subdirectory of the Symfony UX Toolkit or the option `kit_subdirectory`; the form of a question, its choices in a
  `<fieldset>`.
- The Stimulus controller `tour`: the targets highlighted in turn, next, previous, skip and end, the arrows and
  Escape, the focus kept, a status for screen readers, reduced motion; its stylesheet `onboarding.css`.
- The translations in English and French.
- `OnboardingException`, implemented by `InvalidFlow`, `InvalidProgress`, `InvalidAnswer`, `ProgressNotSaved`,
  `UnknownFlow` and `StepRefused`.
- The Flex recipe in `recipe/0.1`: the bundle registered, `config/packages/phil_onboarding.yaml` with no flow and
  `config/routes/phil_onboarding.yaml` with the endpoints of the checklist and the tour.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
