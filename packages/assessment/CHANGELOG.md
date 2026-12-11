# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/assessment` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## 0.1.0-alpha - 2026-12-11

### Added

- `Question`, `Stimulus`, `QuestionType`, `PartialCredit`, `Choice` and `Answer`: one version of a question with its
  stem, interaction, feedback, shared stimulus and up to 20 tags, identifiers of 64 characters at most and bounded
  texts.
- The nine interactions, the vocabulary of QTI 3.0 used as a checklist: one choice or several among 2 to 50, true or
  false, a short answer compared to 1 to 20 patterns with `*` and their percent, a decimal within a tolerance, 2 to 30
  premises matched to targets, 2 to 30 items put in order, a text with 1 to 30 gaps, and an essay marked by hand. Each
  reads an answer or refuses it with a short code, marks it deterministically with the steps that explain the mark, and
  shows the options without the expected answers, the targets and items in the order of the attempt's seed and never in
  the right order.
- A single choice that draws its choices: `draw` choices per attempt, the right one and wrong ones drawn by the
  attempt's seed, in the author's order; `answerShown()` refuses a choice the attempt was not shown, and
  `drawShortfall()` reports a pool smaller than the draw.
- Partial credit declared per type: all or nothing, per part, right minus wrong.
- `Decimal` and `Fraction`: points, tolerances, penalties and shares exact, never floats, each mark rounded once, half
  away from zero, to the millionth.
- `Behaviour`, `Certainty`, `Assessment`, `AssessmentItem` and `Accommodation`: deferred or interactive marking, 1 to
  10 tries at a penalty, certainty-based marking at 1, 2 or 3 times the points and 0, −2 or −6 times them, 1 to 500
  questions, a time limit, attempts and a pass mark; a person's extra time and extra tries.
- `QuestionRepository`, `InMemoryQuestionRepository` and `QuestionBank`: the versioned bank, a corrected question the
  next version of the same one, a question of another type refused, a question that does not differ adding nothing.
- `Attempt`: the versions of the questions and stimuli, the behaviour, the pass mark, the tries and the deadline kept at
  the start; answers recorded until the end, after the server's deadline and its grace refused; the end and its reason
  kept — submitted, time expired, adaptive stop —; essays marked by hand once the attempt ended.
- `Grader`, `AttemptResult` and `ItemResult`: the marks explained step by step, the total, the highest total, the
  answers waiting for a person and the pass.
- `ItemStatistics` and `QuestionStatistics`: the facility and the discrimination of each version of a question, read
  only, and the questions that distinguish too little.
- `DistractorAnalysis`, `DistractorTable` and `ChoiceCount`: for each choice or true-or-false question, the options the
  stronger and the weaker 27 % chose, ranked without that question's mark, the first try of an interactive attempt,
  and the wrong options that draw more of the stronger group.
- `AssessmentDocument`, `QuestionFormat`, `AssessmentFormat` and `AttemptFormat`: the exchange format
  `phil-assessment/1` and the stored attempt, read within 4 MiB and a depth of 32 with the path of each fault, written
  back the same.
- `QuestionImportProfile`, `QuestionRowRule` and `QuestionImportTarget`: the CSV file of questions through
  phil/import-wizard, each row the bank would refuse refused in the dry run with its cell, imported rows saved as new
  versions; `QuestionImportProfile::limits()`, a file of 1 MiB, 500 rows and 32 cells at most, so that the memory a
  file takes while it is read stays bounded.
- The fuzz targets of the exchange format and of the CSV file of questions, and the benchmark of marking, reading and
  the statistics.
- The documentation in `doc/`: installation, questions, marking, bank and attempts, exchange format, CSV import,
  extension points, testing and reference.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
