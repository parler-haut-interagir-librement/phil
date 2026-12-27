# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/assessment-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.3-alpha.

### Fixed

- An answer cleared before saving or sending is taken away. The former one stayed recorded, was sent and marked, and came
  back in the export of the person, without a word. Checkboxes all unchecked, for which a browser sends nothing, are told
  from a question the page did not have by the hidden field `shown[]`: a template of yours that replaces
  `_question.html.twig` adds it. In interactive mode, a try already made stays.

## 0.1.2-alpha - 2026-12-26

### Changed

- The questions of a result, of an attempt to grade and of the page of a question are cards by their `article`, without
  the class `isCard`. They need `phil/ux-css` 0.9: with an earlier one, they lose their frame.
- The notices of the pages are marked `data-slot="alert"`, without the class `isAlert`, which `phil/ux-css` 0.9 no longer
  has. They need `phil/ux-css` 0.8 or later: with an earlier one, they lose their look.
- The development requirements accept `phil/privacy-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.
- Requires `phil/assessment` 0.1.2-alpha; earlier versions are no longer accepted.

### Fixed

- The browser test dresses the pages with the stylesheet of `phil/ux-css`. It loaded that of the kit's own test page, which
  dresses nothing, and found the links of a table too small for a finger.

### Security

- Requires `phil/import-wizard` 0.3.2-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.1-alpha - 2026-12-22

### Changed

- The browser test loads the stylesheet of the UX kit of its own checkout, and no longer the one of the main checkout.
- The list of the attempts to grade reads each question once, however many attempts showed it: it read every question
  of every attempt.
- A test holds the list of the attempts to grade to its number of queries, so that no query is added for each row. The
  development requirements take `phil/dev-tools`, whose `QueryBudget` counts them.

### Security

- Requires `twig/twig` 3.32.1: the security release of Twig of 2026-12-21 fixes the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`, `CVE-2026-156285` and
  `CVE-2026-156286`.

## 0.1.0-alpha - 2026-12-18

### Added

- The messages of the steps `numeric.converted`, `numeric.dimension`, `numeric.unit_refused` and
  `ordering.transitions`, and of the refusal `answer.unknown_unit`; the unit of a numeric question beside its field
  and in its solution.
- `AssessmentTables` and `AssessmentSchemaListener`: the versions of the questions and stimuli, the assessments, the
  accommodations and the attempts in five tables added to the schema the ORM generates, keys and identifiers compared
  byte by byte on MySQL and MariaDB.
- `DbalQuestionBankRepository`, `DbalAssessmentRepository` and `DbalAttemptRepository`: a version written once, an
  attempt written over its revision so that two requests never overwrite each other, and added under its number among
  the person's attempts, unique with the assessment and the person, so that two requests that start one at once never
  add two.
- `Attempts`: an attempt started or resumed within the attempts allowed, never more even when two requests start one at
  once (the second resumes the attempt the first added), with the person's accommodation, its answers
  recorded as the behaviour says, empty answers skipped and refused ones said by position — a choice left out of the
  draw of the attempt among them —, closed at the server's deadline after its grace.
- `Marking` and `BankAdministration`: attempts marked, essays marked by hand, the ended attempts and the statistics of
  the questions; documents of the exchange format imported as new versions, CSV files of questions previewed then
  imported through phil/import-wizard with the refused rows to correct, 1 MiB, 500 rows and 32 cells a row at most: a
  file sent never read past 1 MiB and one byte, a larger one refused with 413 and an incomplete one with 422 before it
  is read, each refusal translated.
- `AttemptPresenter`, `AttemptView` and `ItemView`: what the screens show, the expected answers and the feedback only
  once an answer is final.
- The attempt screens in Twig, plain forms without JavaScript, keyboard first, with the classes of the PHIL UX kit, each
  page in the layout `layout.html.twig` or the application's own named by `phil_assessment.layout`; the Stimulus timer
  that counts the server's time down and says it aloud only at 10, 5 and 1 minutes and at the end.
- The markers' pages and the administration of the bank: results, statistics, essays, versions, imports and
  accommodations.
- `AssessmentVoter`, `AssessmentGuard` and `CsrfProtectionPass`: who takes, answers, sees the results, marks and
  manages; a CSRF token on every form; the pages refused without CSRF protection or Security.
- `AssessmentPrivacy`: a person's attempts and accommodations exported and erased through the contracts of
  phil/privacy-bundle.
- `phil:assessment:import`, the translations in English and French, every count with a form for zero, and the Flex
  recipe.
- The browser test of the screens at 375 pixels, with axe-core and the stylesheet of the PHIL UX kit.
- The documentation in `doc/`: installation, configuration, attempt screens, marking and administration, storage and
  privacy, extension points, testing and reference.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.

### Changed

- A question's draw and order follow `Attempt::seedFor()`, the attempt's identifier with the question's.
- The Flex recipe writes `phil_assessment: ~` and names the defaults in a comment, rather than repeating
  `grace_seconds`, `roles.grader` and `roles.manager`.

### Security

- Requires `symfony/http-foundation`, `symfony/http-kernel`, `symfony/routing` and `symfony/security-core` 8.2.2: the
  security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted.
  The advisories fixed: `symfony/http-foundation` `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726`
  (high), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`;
  `symfony/http-kernel` `CVE-2026-149617` (high), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and `CVE-2026-151743`; `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` and `CVE-2026-149621`; `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` and
  `CVE-2026-149627`.
