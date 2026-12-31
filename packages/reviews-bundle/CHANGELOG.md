# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/reviews-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.3.1-alpha.

### Fixed

- `Reviews::edit()` called without a `Compensation` keeps the one the author declared, where it erased it from the
  review shown; `Compensation::none()` takes it back. The form of the bundle always gives it.
- The documentation installs the recipes of the kit one at a time, and says that `symfony/http-client` is needed: its
  command named several at once, which `ux:install` refuses.
- A page number of the query string too large for an integer, `?page=99999999999999999999`, reads as the furthest page
  again: the Serializer of Symfony 8.2.3 refuses it, and the first page was shown.

## 0.3.0-alpha - 2026-12-29

**When upgrading**: on MySQL and MariaDB, run the migration that the next `doctrine:migrations:diff` writes, which
brings the keys to `utf8mb4_bin` and keeps every row; a member refused as a duplicate can write their review, and
`phil:reviews:recompute` computes again the ratings of subjects taken for one. See [Upgrading from
0.2](doc/installation.md#upgrading-from-02). On PostgreSQL, there is nothing to run. If a migration that dropped the
unique index ran on MySQL, remove the duplicates written since, then the next diff adds it back. On SQLite, the next
diff writes one migration that rebuilds the table with its rows; until it runs, the former constraint still refuses the
duplicates.

### Security

- On MySQL and MariaDB, `Ada` writes a review after `ada`: the tables set no collation, so that they folded case and
  accents, the second review was refused as a duplicate, the vote of one member replaced the other's, and an export or
  an erasure reached both. `ReviewTables::configure()` takes the platform, which the schema listener gives it, and the
  keys take the `utf8mb4_bin` collation.
- Refuses `phil/moderation-bundle` before 0.6.0-alpha when installed, where MySQL let a member out of the sandbox with
  another; earlier versions are no longer accepted.

### Fixed

- `doctrine:migrations:diff` no longer writes a migration that drops the unique index that keeps a member to one review
  of a subject, `uniq_phil_review_author`: every diff after the first did, and that migration removed it on MySQL and
  failed on PostgreSQL. The tables now declare it as a unique index, which is how Doctrine reads it back.

## 0.2.0-alpha - 2026-12-26

**To do when upgrading**: run the migration that adds the column `version` to `phil_review`, before the new code serves
requests; the reviews already there take 0.

### Security

- **Break.** A review is saved only over the version it was read at. `Reviews` read a review, changed it and wrote all
  of it again: an edit, a response or a contest that crossed a withdrawal published the withdrawn review again, one that
  crossed an erasure brought its author and text back, and one that crossed a removal left scores without a review.
  `ReviewRepository::save()` now throws `StaleReview` and writes nothing; `Reviews` reads the review again and checks its
  rules again, three times at most, then refuses with a `ReviewRefused` that the page translates. The erasure of a
  person does the same, and fails rather than report an author gone who is not. A store of your own keeps the version
  (`Review::$version`), and a review saved is read again before it is saved a second time.
- `ReviewRepository::published()` and `RatingRepository::ranking()` refuse a limit under 1 and an offset under 0 with
  `InvalidReview`, before any query: SQLite reads every row for a negative limit.

### Changed

- The development requirements take `phil/ux-kit-bundle` 0.11, the minor version released with it, and no earlier one.
- The development requirements accept `phil/privacy-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.

## 0.1.6-alpha - 2026-12-22

### Changed

- The development requirements take `phil/structured-data` 0.2, the minor version published on 2026-12-18, and no
  earlier one.
- The development requirements take `phil/ux-kit-bundle` 0.10, the minor version released with it, and no earlier one.
- The development requirements take `phil/moderation-bundle` 0.5, the minor version released with it, and no earlier
  one.
- The test kernel draws with the UX kit of its own checkout: it read the one of the main checkout first, so that the
  tests run in a worktree proved another version of the kit.
- A test holds the page of a subject to its number of queries, so that no query is added for each row. The development
  requirements take `phil/dev-tools`, whose `QueryBudget` counts them.

### Security

- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.

## 0.1.5-alpha - 2026-12-18

### Changed

- The development requirements take `phil/ux-kit-bundle`, the new name of `phil/ux-kit`, which the suggestions name too.

### Security

- Refuses `symfony/routing` and `symfony/security-core` before 8.2.2 when installed: the package runs them when the
  application has them, and the security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` and
  `CVE-2026-149621`; `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` and `CVE-2026-149627`.

## 0.1.4-alpha - 2026-12-16

### Changed

- The development requirements take `phil/privacy-bundle` 0.6, `phil/spam-protection-bundle` 0.4 and `phil/ux-kit` 0.9,
  the minor versions published on 2026-12-11, and no earlier ones.

### Security

- Requires `symfony/http-foundation`, `symfony/http-kernel` and `symfony/serializer` 8.2.2: the security releases of
  Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted. The advisories fixed:
  `symfony/http-foundation` `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`;
  `symfony/http-kernel` `CVE-2026-149617` (high), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and `CVE-2026-151743`; `symfony/serializer` `CVE-2026-149609`
  (high), `CVE-2026-149611` (high), `CVE-2026-149613` (high), `CVE-2026-149614` (high), `CVE-2026-151725` (high),
  `CVE-2026-149615` and `CVE-2026-149636`.

## 0.1.3-alpha - 2026-12-11

### Security

- Requires Symfony UX 3.9 (`symfony/ux-twig-component`), for its hardening of the requests the components answer;
  earlier versions are no longer accepted.

## 0.1.2-alpha - 2026-12-02

### Fixed

- Each plural of the catalogue `phil_reviews+intl-icu` (`page.reviews`, `summary.average`, `summary.too_few`,
  `summary.criterion`, `summary.times`, `form.superlatives`) names the category `one` beside its exact `=1`, as the
  plural rules of English and French ask for whole numbers and as a translation tool looks for; the text of `=1` stays,
  and `one` takes the singular.

## 0.1.1-alpha - 2026-12-01

### Changed

- The development requirements accept `phil/privacy-bundle` 0.4 and `phil/ux-kit` 0.6, the minor versions of their main
  branches and no earlier one, so that the package installs on its own beside those packages.
- Requires `symfony/serializer`, `symfony/property-access` and `symfony/property-info` 8.2: the pages read their query
  string with `#[MapQueryString]`, and need the Serializer of FrameworkBundle, on whenever `symfony/serializer` is
  installed.
- Suggests `ext-intl`, with which the translator formats the ICU messages of the labels that follow a count.

### Fixed

- The page of a subject's reviews reads `?order=` and `?page=` into `ReviewsQuery` with `#[MapQueryString]` and
  `skip_invalid_attributes`: an order or a page of the wrong type (`?page=abc`, `?order[]=lowest`) reads as its default
  instead of answering 400, a page below 1 as the first, and a page past the last still shows the last.
- The labels that follow a count (`page.reviews`, `summary.average`, `summary.too_few`, `summary.criterion`,
  `summary.times`, `form.superlatives`) are ICU messages of the catalogue `phil_reviews+intl-icu`, given `{count}`: a
  count of 0 no longer makes the translator throw an `InvalidArgumentException`, which answered 500, and French puts 0
  and a fraction in the singular, as its plural rules ask. A number is printed in the format of the locale (`1,000,000`,
  `1 000 000`). An application that overrides one of these keys moves it to its own `phil_reviews+intl-icu` catalogue,
  in ICU MessageFormat.

## 0.1.0-alpha - 2026-11-24

### Added

- `PhilReviewsBundle` and its configuration `phil_reviews`: the connection, the ports, the layout, the size of a page,
  the erasure, the removal criteria, the spam protection, the rate limits, and the types of subject with their scale,
  criteria, superlatives, participants, window, prior and length of text.
- The reviews (`Domain\Model\Review`): an overall score and the scores of the criteria of the type, a title, a text,
  up to three superlatives, the compensation received, the mark of a verified purchase or attendance, the origin, the
  state of moderation, the public response and the contest of a withdrawal; their values (`SubjectRef`, `MemberId`,
  `ReviewId`, `ReviewContent`, `Compensation`, `Response`, `Contest`, `Participation`).
- `Application\Reviews`: one review per member and subject, its edition, the votes of helpfulness — one per member,
  changed or taken back —, the responses of the members `ResponderPolicy` admits, the withdrawal under a published
  criterion, the review held while the moderation looks at it, its publication again, the contest of a withdrawal
  and its outcome, the reviews reserved to the participants within the window of their type, and the reasons a member
  may not review a subject.
- `Application\Ratings` and `Domain\ValueObject\RatingSummary`: the count, the sum, the weighted average under the
  published prior of the type (`BayesianPrior`), the average of each criterion, the superlatives given most often, the
  reviews not collected on the site and the suspension of a subject; computed again after each change, idempotent and
  serialised on the subject; the ranking of a type by weighted average.
- `Application\RemovalCriteria`: the published criteria under which a review is withdrawn, and the criterion a public
  reason of the moderation names.
- The ports `CurrentReviewer`, `Participations`, `ResponderPolicy`, `SubjectDirectory` and `ReviewerDirectory`, with
  their defaults: Symfony Security's user, no participation, Symfony Security's attribute, and the identifiers.
- The events `ReviewWritten`, `ReviewWithdrawn`, `ReviewPublished` and `ContestFiled`, which carry identifiers only.
- The DBAL stores `DbalReviewRepository` and `DbalRatingRepository`, their tables (`ReviewTables`), moments in
  `datetime_utc_immutable`, and `SchemaListener`, which adds them to the schema the ORM generates.
- `ReviewTarget` and `ModerationDecisionListener`: the reviews reported in the queue of `phil/moderation-bundle`, a
  decision that hides or removes one withdrawn under the criterion its public reason names, or published again.
- `ReviewPrivacy`: the reviews, votes and responses of a member in the export of `phil/privacy-bundle`, and their
  erasure — the reviews anonymised or removed, as the configuration says, and the ratings computed again.
- `AggregateRatings` and the Twig function `phil_reviews_aggregate_rating()`: the schema.org `AggregateRating` of a
  subject through `phil/structured-data`, only when every published review was collected on the site.
- The pages (`ReviewsController`, `config/routes.php`): the summary of the ratings, the reviews in four orders and by
  page, the forms of the review, the votes, the responses and the contests, without JavaScript, under the stateless
  CSRF check; `SpamGuard`, the review form held to `phil/spam-protection-bundle`; `RateLimitRoutes`, the rules of
  `phil/rate-limit-bundle` given to the forms.
- The templates, drawn with the recipes `Rating`, `Button`, `Badge`, `Input`, `Checkbox` and `Textarea` of the kit,
  the Twig functions `phil_reviews_kit()`, `phil_reviews_name()`, `phil_reviews_summary()` and `phil_reviews_type()`,
  and the translations in English and French.
- The Stimulus controller `helpful`, which sends a vote in the background and writes the counts again.
- The command `phil:reviews:recompute`.
- The Flex recipe in `recipe/0.1`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
