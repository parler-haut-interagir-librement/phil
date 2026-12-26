# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/qa-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.3.1-alpha.

### Fixed

- The pages have no inline style any more, which a strict content security policy refused: their look comes from
  `public/qa.css`, which `assets:install` publishes.
- The pages follow the dark theme of the reader, and a long address breaks instead of widening a page of 320 pixels.

## Unreleased

The next version is 0.3.0-alpha.

### Added

- `phil_qa.user_blocks` names the service of `phil/user-blocks` whose blocks refuse the answers and votes between two
  members. See [Blocks](doc/questions-and-answers.md#blocks).
- The port `InteractionsInterface`, for an application that keeps its blocks elsewhere.

### Changed

- The development requirements name `phil/bench`, which runs the benchmarks.

## 0.2.1-alpha - 2026-12-22

### Security

- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.

## 0.2.0-alpha - 2026-12-08

### Added

- The Twig templates `@PhilQa/questions.html.twig` and `question.html.twig`, with a layout of their own and their
  English and French messages in the `phil_qa` domain: the listing with its orders and pages, and the page with the
  accepted answer first, the reader's votes, the reason of a closing and the original of a duplicate. Bodies show as
  plain text until the application overrides the `post_body` block; its forms go in `post_actions` and `answer_form`.

## 0.1.0-alpha - 2026-12-02

### Added

- Questions in sections the application names — a course, a group, a category —, with a title of 10 to 150 characters
  and a body of up to 30,000 in the format the application renders; revised by their author or a moderator, deleted by
  their author while unanswered or by a moderator.
- Answers to open questions, one per member by default (`one_answer_per_member`) and at most 1,000 per question;
  revised by their author or a moderator, deleted by their author while not accepted or by a moderator.
- One accepted answer per question, by its author or a moderator in their stead; accepting another replaces it.
- Closing by a moderator with a reason — `duplicate`, `off_topic`, `needs_details`, `opinion_based` —, a duplicate
  pointing to the canonical question of its section, never to a chain; reopening.
- Votes for questions and answers, never against and never for one's own post, one per member and post; the count
  read again from the votes after each change.
- `QaPolicyInterface`, which decides who asks, answers, votes and moderates in a section; `OpenQaPolicy` by default,
  with the `moderators` of the configuration.
- Recognitions of the author of an upvoted or accepted post through `RecognitionsInterface`, withdrawn exactly; none by
  default, or the reputation of `phil/reputation` through `reputation.service` and `reputation.kinds`.
- `QaPages`: the questions of a section by Newest, Active, Unanswered, Top or Hot, ties to the newest then the
  identifier; the page of a question with its accepted answer first and the others by the Best sort of `phil/ranking`,
  the newest or the oldest; the posts a member voted for.
- The Hot key of `phil/ranking` stored on each question with the instant it settles to zero, and
  `QaMaintenance::refreshKeys()`, which refreshes the keys still decaying in bounded batches.
- `QaMaintenance::remindAcceptance()`: one reminder, `AcceptanceReminderDue`, for an answered question without an
  accepted answer after `reminder_days`; never by default.
- `QaMaintenance::forgetMember()`: an erased member's votes removed with what they gave, their posts, acceptances and
  closings given to the `stand_in` member.
- `QaPageJsonLd`: the schema.org `QAPage` of a page, and its encoding escaped for a `<script>` element.
- Doctrine and memory stores, with the Doctrine attribute mapping added to the ORM: `phil_qa_question`,
  `phil_qa_answer` and `phil_qa_vote`.
- PSR-14 events with identifiers only: `QuestionAsked`, `QuestionClosed`, `QuestionReopened`, `QuestionDeleted`,
  `AnswerPosted`, `AnswerDeleted`, `AnswerAccepted`, `AnswerUnaccepted`, `AcceptanceReminderDue`.
- The bundle configuration `phil_qa`: store, entity manager, policy, moderators, ranker, reputation, one answer per
  member, reminder delay and stand-in.
- A benchmark of the fullest page of a question and of the Hot listing.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
