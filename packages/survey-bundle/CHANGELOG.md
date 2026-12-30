# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/survey-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.4.1-alpha.

### Changed

- Accepts `phil/forms-bundle` 0.6, the minor version its main branch opens, as well as 0.4 and 0.5.

## 0.4.0-alpha - 2026-12-26

### Added

- `rate_limit`, the limit of the public form: 60 responses per 10 minutes from one network to one questionnaire, on by
  default. Past it, the page answers 429 with `Retry-After` and keeps what was typed.
- The recipe of 0.4, in `recipe/0.4`.

### Changed

- **Break.** In the `prod` environment, the container does not build while the limit counts in a cache pool local to each
  server, which `cache.app` is by default. Name a pool on a shared store in `rate_limit.cache_pool`, or set
  `rate_limit.single_server: true` when the application runs on one server.
- `questionnaire.html.twig` receives `limited`, true when the limit refused the response. Your own version of the template
  shows `survey.limited` with it, or the page is shown again without a reason.
- Accepts `phil/forms-bundle` 0.5, the minor version its main branch opens, as well as 0.4.4 and later 0.4.
- Requires `phil/rate-limit` 0.2, the minor version its main branch opens, and no earlier one.
- The development requirements accept `phil/privacy-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.

### Fixed

- A respondent who sends the form twice is told that their answers were received and kept, and that nothing was added:
  the second click showed the errors of its answers, or that the questionnaire was closed when it had closed since.

### Security

- Requires `phil/import-wizard` 0.3.2-alpha, its latest security release; earlier versions are no longer accepted.
- The public form of a questionnaire is limited: anyone could send it without end, and fill the tables, the quotas and
  the results.
- The names of the columns the repositories write in their statements are checked: anything but a plain name is refused
  before a query is made. The bundle gives constants only, so no released version could be injected through them.

## 0.3.5-alpha - 2026-12-22

### Security

- Requires `twig/twig` 3.32.1: the security release of Twig of 2026-12-21 fixes the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`, `CVE-2026-156285` and
  `CVE-2026-156286`.
- Requires `phil/forms-bundle` 0.4.4-alpha, its latest security release; earlier versions are no longer accepted.

## 0.3.4-alpha - 2026-12-18

### Changed

- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.2.

### Security

- Requires `phil/forms-bundle` 0.4.3-alpha, its latest security release; earlier versions are no longer accepted.

## 0.3.3-alpha - 2026-12-16

### Changed

- Requires `phil/url` 0.2, the minor version published on 2026-12-15, and no earlier one.
- Requires `phil/forms-bundle` 0.4 and `phil/import-wizard` 0.3, the minor versions published on 2026-12-11, and no
  earlier ones.
- The development requirements take `phil/privacy-bundle` 0.6, the minor version published on 2026-12-11, and no earlier
  one.

### Security

- Requires `symfony/http-foundation`, `symfony/http-kernel` and `symfony/routing` 8.2.2: the security releases of
  Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted. The advisories fixed:
  `symfony/http-foundation` `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`;
  `symfony/http-kernel` `CVE-2026-149617` (high), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and `CVE-2026-151743`; `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` and `CVE-2026-149621`.
- Requires `phil/forms-bundle` 0.4.2-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/import-wizard` 0.3.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.3.2-alpha - 2026-12-08

### Security

- Requires `phil/forms-bundle` 0.3.1-alpha, whose messages no longer copy a recipient's address, and show a webhook URL
  by its origin alone; earlier versions are no longer accepted.
- Requires `phil/import-wizard` 0.2.0-alpha, which bounds the cells of a whole file and reads its rows one at a time;
  earlier versions are no longer accepted.

### Changed

- Requires `phil/url` 0.1.6-alpha, released beside this version; earlier versions are no longer accepted.
- `DbalResponseRepository` waits before it retries a deadlock on the `clock` service, `ClockInterface::sleep()`, no
  longer by `usleep()`: it takes Symfony's clock last, optional, `Clock::get()` without one. `symfony/clock` is required.

## 0.3.1-alpha - 2026-12-02

### Fixed

- Each plural of the catalogue `phil_survey+intl-icu` (`survey.errors`, `survey.results.responses`) names the category
  `one` beside its exact `=1`, as the plural rules of English and French ask for whole numbers and as a translation tool
  looks for; the text of `=1` stays, and `one` takes the singular.

## 0.3.0-alpha - 2026-12-01

### Changed

- The development requirements accept `phil/privacy-bundle` 0.4, the minor version of its main branch and no earlier
  one, so that the package installs on its own beside that bundle.
- Requires Symfony 8.2.0 stable.
- The schedule `phil_survey` is stateful by default: the bundle prepends `stateful: true` and
  `process_only_last_missed_run: true` to `scheduler.schedules.phil_survey` of Symfony 8.2, so that a worker that
  restarts resumes where the last one stopped, sends a missed run once, and runs under the lock `scheduler_phil_survey`
  of `lock.factory` when that service exists. The application's own `scheduler.schedules.phil_survey` passes over these
  options; the doc says how to share the pool and the lock between hosts.
- Suggests `ext-intl`, with which the translator formats the ICU messages of the labels that follow a count.

### Removed

- `schedule.lock_factory` and `schedule.state_pool`, and the matching arguments of `SurveySchedule`:
  `scheduler.schedules.phil_survey` sets the lock and the pool of the schedule. The development requirements drop
  `symfony/lock` and `symfony/cache-contracts`.

### Fixed

- The labels that follow a count (`survey.errors`, `survey.results.responses`) are ICU messages of the catalogue
  `phil_survey+intl-icu`, given `{count}`: a count of 0 no longer makes the translator throw an
  `InvalidArgumentException`, which answered 500, and French puts 0 and a fraction in the singular, as its plural rules
  ask. A number is printed in the format of the locale (`1,000,000`, `1 000 000`). An application that overrides one of
  these keys moves it to its own `phil_survey+intl-icu` catalogue, in ICU MessageFormat.

### Security

- Requires `phil/forms-bundle` 0.3, the minor version published on 2026-12-01: 0.2.1-alpha and earlier, which accepted a
  `twig/twig` whose sandbox 3.31.1 fixed until 0.2.2-alpha, are no longer accepted.
- Requires `phil/url` 0.1.2-alpha, which reads a path as a browser opens it, so that `..` and its encodings no longer
  get past an allowed prefix; earlier versions are no longer accepted.

## 0.2.0-alpha - 2026-11-27

### Added

- The CSV import of the questions of a questionnaire through `phil/import-wizard`: `QuestionCsvProfile`, one row per
  question by its identifier, with its type, label, help, choices and rows written `value = label` or by position,
  bounds, section and the usual English and French headers, a file of 1 MiB, 300 rows and 32 cells at most;
  `QuestionRowRule`, which refuses in the dry run each row the questionnaire would refuse, with the cell at fault;
  `QuestionImportTarget`, which replaces a question in place with its condition kept, moves it to the section a row
  names, adds the new ones, creates a questionnaire that does not exist, and refuses only the rows the questionnaire
  refuses as a whole; `QuestionImports`, the public service of the dry run and the import.
- The command `phil:survey:import-questions`: the dry run line by line, and the import with `--write`.
- The fuzz target `survey-question-csv`, and the documentation of the import in `doc/csv-import.md`.

## 0.1.1-alpha - 2026-11-25

### Security

- The marks of participation were the HMAC under `secret` itself, `%kernel.secret%` by default, which other bundles
  keyed their own hashes with. `Participations` derives its key by HKDF-SHA256 under `phil_survey.participation`
  (`Participations::USAGE`). The marks kept change: a member who answered before the update can answer once more, and a
  request about them no longer finds their earlier marks.

## 0.1.0-alpha - 2026-11-24

### Added

- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The Flex recipe, in `recipe/0.1`.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
- The questionnaire model: sections, questions of twelve types — text, long text, email, number, date, yes or no,
  single and multiple choice, ranking, scale, Net Promoter Score and matrix —, computed variables, endings and quotas,
  each checked when built; free answers checked by `phil/forms-bundle`, choices, marks, rankings and matrix rows by the
  rules of `phil/poll`.
- Conditions stored as JsonLogic structures and evaluated by `phil/form-logic`: a question's and a section's
  condition read the questions before them, typed; endings and quotas read every question, each matrix row and every
  computed variable.
- The JSON exchange format `phil-survey/1`, bounded and strict, with its JSON schema in `schema/`, and the commands
  `phil:survey:export` and `phil:survey:import`.
- `Submissions`: the server judges every response, drops the hidden questions, gives every error at once, chooses the
  first ending whose condition holds, and records the response with the respondent's mark and the quotas' counts in one
  transaction.
- Endings with a profile, and redirects checked by `phil/url` against the origins the application allows, when saved
  and when used; never an open redirect.
- Cross quotas kept by atomic counters — a conditional update in the transaction —, tested with concurrent processes
  on MySQL and PostgreSQL; a full quota screens the respondent out and keeps nothing.
- Anonymous responses by default: no respondent, no IP address, a UUID v4 identifier and the day only as their instant;
  the marks of participation keep a keyed digest, with no time and no reference to a response.
- Session feedback, open from a number of minutes before the session to a number of minutes after it, the sessions
  given by the `FeedbackSessions` port.
- Addenda added after sending, by a token only the respondent holds, its SHA-256 kept.
- `Results`: the counts of `phil/poll` from the stored answers, withheld below the questionnaire's minimum, whole or
  question by question; results shown to respondents after answering, off by default.
- A retention per questionnaire, and the purge `PurgeSurveyResponses`, idempotent, on the schedule `phil_survey` with
  a lock and a state.
- Templates: the `QuestionnaireTemplates` port, the providers tagged `phil_survey.template_provider`, and the
  `session_feedback` template.
- The responses that name a person, and their marks, in the export and the erasure of `phil/privacy-bundle`.
- The pages: the questionnaire without JavaScript, its anonymity said before the first question, the ending, the
  results and the addendum, in English and French; the Stimulus controller `progress` shows a question or a section at
  a time with the progress, beside the `logic` controller of `phil/form-logic`.
- The documentation in `doc/`: installation, configuration, questionnaires, responses, results with retention and
  privacy, pages, extension points, testing and reference, indexed by the README.
