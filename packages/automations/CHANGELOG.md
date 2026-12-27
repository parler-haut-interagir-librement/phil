# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/automations` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.0-alpha.

### Added

- `StepCounts`: how many runs passed each step of an automation, were filtered there or failed there, to see where it
  stops without opening the runs one by one. `AutomationEngine` takes one as its last argument, `$counts`, and counts
  nothing without it; `StepCount::ofEach()` lists every step of a definition with its counts. The counts name no run and
  no subject, and stay after the purge of the runs.
- `DbalStepCounts`, whose table `phil_automation_step_count` a migration adds, and `InMemoryStepCounts`.

## 0.1.5-alpha - 2026-12-22

### Fixed

- A delay, a retry and the lease of a run last the time set around a change of time, when the clock runs in a timezone
  that has one: it was an hour off.

## 0.1.4-alpha - 2026-12-18

### Changed

- Requires `phil/ddd` 0.1, the vocabulary shared by the libraries and bundles that model a domain. `InvalidDefinition`
  and `InvalidPayload` implement `Phil\Ddd\Exception\DomainError`: an application catches them with the other errors of
  the domain in a single `catch`. `UnknownComponent` and `ActionFailed`, a registry and the failure of an action, stay
  as they were.
- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.2.

## 0.1.3-alpha - 2026-12-16

### Changed

- Requires `phil/url` 0.2, the minor version published on 2026-12-15, and no earlier one.
- Accepts `phil/standard-webhooks` 0.2, the minor version published on 2026-12-16, as well as 0.1.

### Security

- Requires `symfony/cache`, `symfony/expression-language`, `symfony/http-client` and `symfony/http-foundation` 8.2.2:
  the security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer
  accepted. The advisories fixed: `symfony/cache` `CVE-2026-149635` (high) and `CVE-2026-149637` (high);
  `symfony/expression-language` `CVE-2026-149633` (high); `symfony/http-client` `CVE-2026-151740` (high),
  `CVE-2026-149624`, `CVE-2026-149625`, `CVE-2026-149634`, `CVE-2026-149651`, `CVE-2026-149652`, `CVE-2026-151737`,
  `CVE-2026-151741` and `CVE-2026-149626`; `symfony/http-foundation` `CVE-2026-149603` (high), `CVE-2026-149628` (high),
  `CVE-2026-151726` (high), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` and
  `CVE-2026-150267`.

## 0.1.2-alpha - 2026-12-08

### Changed

- Requires the latest minor of each dependency (`symfony/http-client-contracts` 3.8, `symfony/service-contracts` 3.8),
  and of each development requirement (`doctrine/dbal` 4.6).
- Requires `phil/url` 0.1.6-alpha, released beside this version; earlier versions are no longer accepted.

## 0.1.1-alpha - 2026-11-14

### Added

- `ValidatedDefinitions`: `Definitions` in front of another store that refuse, with every problem, a definition the
  `DefinitionValidator` does not accept, its conditions parsed by the evaluator that runs them; the installation
  wires it in front of `DbalDefinitions`.

## 0.1.0-alpha - 2026-11-13

### Added

- `AutomationDefinition`, `Step` (action, delay, filter, branch), `StepPath`, `Condition`, `TriggerReference`,
  `Options` and `AutomationId`: a definition as data, bounded in steps, nesting, options and sizes.
- `DefinitionReader` and `DefinitionWriter`: the JSON of a definition, read strictly and written canonically.
- `Catalogue`, `ComponentDescription`, `OptionSpec`, `OptionType` and `DefinitionValidator`: the registered triggers,
  actions and condition languages, their options for a builder, and the check of a definition before it is published.
- The ports `Trigger`, `Action`, `CompensableAction`, `ConditionEvaluator`, `Definitions`, `RunStore` and
  `WebhookKeys`, and the attributes `AsAutomationTrigger` and `AsAutomationAction`.
- `ExpressionConditions` on `SafeExpressionLanguage`: conditions in Symfony's ExpressionLanguage without functions,
  over the run's payload, outputs and subject, with a bounded cache.
- `AutomationEngine`: one run per event key, a lease held by a save over the revision read, actions with idempotency
  keys, delays, filters, branches, retries with a backoff from 30 seconds to an hour, and compensation in reverse
  order.
- `Payload`, `TriggerMatch`, `ActionContext`, `AutomationRun`, `RunId`, `RunState` and `CompletedStep`: runs that hold
  identifiers only.
- `AdvanceRun`, `ResumeDueRuns`, their handlers and `AutomationsSchedule` for Symfony Messenger and Scheduler.
- `WebhookAction`: a JSON `POST` signed as Standard Webhooks, one `webhook-id` per step of a run, behind Symfony's
  `NoPrivateNetworkHttpClient`.
- `InMemoryDefinitions`, `InMemoryRunStore`, `DbalDefinitions` and `DbalRunStore`, tested on MySQL 8.4 and
  PostgreSQL 17.
- A fuzz target for `DefinitionReader`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
