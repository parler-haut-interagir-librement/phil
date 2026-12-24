# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/faq-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.6-alpha.

### Changed

- The sections and their questions are marked `data-slot="accordion"`, `accordion-item`, `accordion-trigger` and
  `accordion-content`, without the classes `isAccordion…`, which `phil/ux-css` 0.9 no longer has. They need `phil/ux-css`
  0.8 or later: with an earlier one, they lose their look. The BEM classes stay.

### Security

- Requires `phil/markup` 0.6.0-alpha, its latest security release; earlier versions are no longer accepted.

## 0.2.5-alpha - 2026-12-22

### Changed

- The test kernel draws with the UX kit of its own checkout: it read the one of the main checkout first, so that the
  tests run in a worktree proved another version of the kit.
- The list of the administration reads the questions of every section in one query: it made one per section.
  `FaqRepository::questions()` reads them for display only: a change made to one of them is not stored.
- A test holds the list of the administration to its number of queries, so that no query is added for each row. The
  development requirements take `phil/dev-tools`, whose `QueryBudget` counts them.

### Security

- Requires `twig/twig` 3.32.1: the security release of Twig of 2026-12-21 fixes the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`, `CVE-2026-156285` and
  `CVE-2026-156286`.

## 0.2.4-alpha - 2026-12-18

### Changed

- The development requirements take `phil/ux-kit-bundle`, the new name of `phil/ux-kit`, which the suggestions name too.

### Security

- Requires `symfony/ux-twig-component` 3.9.1: the security release of Symfony UX of 2026-12-16 pairs it with the patched
  `symfony/ux-live-component`, which requires it, and earlier versions are no longer accepted.
  `symfony/ux-twig-component` has no advisory of its own; the advisories of `symfony/ux-live-component` it goes with:
  `CVE-2026-152708`, `CVE-2026-152709`, `CVE-2026-152722`, `CVE-2026-152727`, `CVE-2026-152733`, `CVE-2026-152734` and
  `CVE-2026-153407`.
- Refuses `symfony/security-core` before 8.2.2 when installed: the package runs it when the application has it, and the
  security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted.
  The advisories fixed: `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` and `CVE-2026-149627`.
- Requires `phil/markup` 0.5.0-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/structured-data` 0.2.0-alpha, its latest security release; earlier versions are no longer accepted.

## 0.2.3-alpha - 2026-12-16

### Security

- Requires `symfony/http-foundation`, `symfony/http-kernel` and `symfony/routing` 8.2.2: the security releases of
  Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted. The advisories fixed:
  `symfony/http-foundation` `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`;
  `symfony/http-kernel` `CVE-2026-149617` (high), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and `CVE-2026-151743`; `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` and `CVE-2026-149621`.
- Requires `phil/markup` 0.4.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.2.2-alpha - 2026-12-15

### Security

- Refuses `easycorp/easyadmin-bundle` before 5.11.2 when it is installed: the security release of 2026-12-15 fixes the
  advisories on the versions up to 5.11.1, among them custom actions and nested forms that bypass
  `setEntityPermission()` or the `EA_ACCESS_ENTITY` voters, search, filters and sorting that read restricted fields, and
  uploaded files saved under an executable or HTML extension. The 22 advisories of 2026-12-15, all fixed in 5.11.2:
  `GHSA-6f79-wg5c-74vr` and `GHSA-cvr9-v475-4f6g` (high); `GHSA-3cr4-466w-9j8g`, `GHSA-3mpj-pg6f-9x92`,
  `GHSA-56hr-3hgv-4vhj`, `GHSA-5gf3-4xf8-c4gv`, `GHSA-7cqh-6xmc-mc82`, `GHSA-7jxc-c45j-363w`, `GHSA-8g6j-953x-4wh6`,
  `GHSA-8p36-cxcp-xg24`, `GHSA-f535-mffv-3hgr`, `GHSA-gv25-jrv5-cqj3`, `GHSA-hrrm-67rx-mcwv`, `GHSA-hv2m-4qpv-pj6g`,
  `GHSA-qgg8-6wx2-m7vw`, `GHSA-rh3m-7xvp-gfxc`, `GHSA-w7f5-c3qg-37r8`, `GHSA-wp2c-2c4w-fhmv` and `GHSA-xhhj-2rrf-xx5c`
  (moderate); `GHSA-2jh6-r7qp-8fg4`, `GHSA-3rf5-v82h-xgqv` and `GHSA-84qg-g3px-fp77` (low).

### Changed

- Accepts `phil/markup` 0.4, the minor version its main branch opens, as well as 0.3.2.

## 0.2.1-alpha - 2026-12-11

### Security

- Requires Symfony UX 3.9 (`symfony/stimulus-bundle`, `symfony/ux-twig-component`), for its hardening of the requests
  the components answer; earlier versions are no longer accepted.
- Refuses `easycorp/easyadmin-bundle` before 5.11 when it is installed, 5.11 escaping the formatted value of
  `ColorField` in its `title` attribute and bounding the page number of an index; the advisories fixed in 5.10.1 and
  5.10.2 (GHSA-c5xv-2j99-45jj, GHSA-79rr-99xc-qph7, GHSA-h56q-w6ch-5948, GHSA-mfxg-4563-r7p4, GHSA-h72x-jh3r-wmqj) stay
  excluded.

## 0.2.0-alpha - 2026-12-08

### Security

- Requires `phil/markup` 0.3.2-alpha, which bounds the size of the tables it renders; earlier versions are no longer
  accepted.

### Changed

- The configuration page tells what a failure between the two writes of a vote does: the token stays spent and the
  vote is lost, a double vote stays impossible. A test plays that failure.
- The administration routes take their identifiers with `Requirement::UUID` of symfony/routing instead of their own
  expression: a section or a question is now routed only under a UUID of version 1 or 3 to 8 with its RFC 9562
  variant, in lowercase, as `Uuid::v7()` draws it; any other value of the same shape, the nil UUID among them, is a 404
  of the router rather than of the controller.

## 0.1.2-alpha - 2026-12-01

### Security

- Requires `phil/structured-data` 0.1.1-alpha, which reads an address property as a browser does, so that a user name no
  longer passes for the host; earlier versions are no longer accepted.

## 0.1.1-alpha - 2026-11-25

### Changed

- The development requirements take `easycorp/easyadmin-bundle` 5.10.4 or later, the release that fixes
  GHSA-f7rw-7wx5-3c54: a link to a route, like the menu links of this bundle, passed its `routeParams` to the controller
  of that route as arguments.

### Security

- The vote tokens were signed with the HMAC under `%kernel.secret%` itself, which other bundles keyed their own hashes
  with. `VoteTokens` derives its key by HKDF-SHA256 under `phil_faq.vote_token` (`VoteTokens::USAGE`). A page served
  before the update votes no more: it is served again with a new token.
- Conflicts with `easycorp/easyadmin-bundle` below 5.10.4, the release that fixes GHSA-f7rw-7wx5-3c54: an application
  cannot install this bundle next to a vulnerable EasyAdmin, which stays optional.

## 0.1.0-alpha - 2026-11-24

### Added

- `Domain\Model\Section` and `SectionTranslation`: a section, its key — its anchor — kept when its title changes, its
  place, and its title per language; `Question` and `QuestionTranslation`: a question, its anchor made once and kept,
  its place in its section, its totals of useful and not useful answers, and per language its wording, its answer as
  written and as purified HTML, its publication and the moment it changed, in UTC; `UnansweredSearch`, a total per
  language and normalized search with its latest day; `SpentVoteToken`, the hash of a token used for a question. The
  tables are prefixed `phil_faq_`.
- `Domain\ValueObject\Locale` — `fr-CA` read as `fr_CA`, its language as fallback, its BCP 47 tag — and `VoteCount`;
  the ports `FaqRepository`, `UnansweredSearchRepository` and `SpentVoteTokenRepository`; `InvalidFaq`, and
  `FaqException` for everything the bundle throws.
- `Application\FaqEditor`: sections and questions added, titled, written in each language, published, placed before
  another or at the end, removed; keys and anchors made from the first title or wording and numbered when taken;
  answers in Markdown, HTML or text read by `phil/markup` and purified at its `forum` level.
- `Application\FaqPages`: the page of a language, each question in its locale or its language, published only, the
  sections without a question left out, at most `max_questions`; the search kept to the questions holding every word,
  accents and case aside, through `QueryNormalizer`, with the views `FaqPage`, `SectionView` and `QuestionView`.
- `Application\HelpfulVotes` and `VoteTokens`: a vote token per page, 16 random bytes and an expiry signed with
  HMAC-SHA-256 under the application's secret, that votes once per question; the votes held back per question through
  the `Throttle` port; `AlreadyVoted`, `VoteRefused`, `TooManyRequests`, `UnknownQuestion` and `UnknownSection`.
- `Application\UnansweredSearches`: a search that finds nothing counted, normalized, per language and per day in UTC,
  from three characters, held back per language.
- `Application\FaqStructuredData`: the `FAQPage` JSON-LD of the questions shown, in the language of the page, through
  `phil/structured-data`; `FaqMarkdown`: the same questions as Markdown for an `llms.txt` file.
- `Application\FaqTransfer`: every section and question as plain data, and back, matched by key and anchor, the shape
  checked first and the changes made in one transaction.
- `Infrastructure\Doctrine\DoctrineFaqRepository`, `DbalUnansweredSearches` and `DbalSpentVoteTokens`: the store in
  the Doctrine ORM, a vote counted by one `UPDATE`, a total started or added to whatever comes at the same time, a token
  spent once by its primary key, the expired ones forgotten.
- `Infrastructure\Twig\Components\FaqComponent`, the Twig component `PhilFaq`: the search form, the sections, each
  question a `details` element whose `id` is its anchor with its share link and copy button, the vote form, the link to
  the contact form after a search without answer, and the JSON-LD; drawn with the recipes `Button`, `Input` and
  `CopyButton` of the PHIL UX kit, under the subdirectory of the Toolkit.
- `Infrastructure\Http\FaqController`, `FaqGuard` and `config/routes.php`: the page, filtered by its `q` and counting a
  search without answer; the vote, from a plain form that comes back to a path of the site or from the controller in
  JSON; the count of a search without answer; Symfony's stateless CSRF check of the token `phil_faq`.
- `assets/src/faq_controller.js`, with `lib/search.js` and `lib/voted.js`: the search as one types, folded as the
  server folds it, a search still without answer after a pause counted once, the question of the address opened, the
  votes sent without leaving the page and remembered in the browser's own storage; `assets/package.json` for Symfony
  Flex and StimulusBundle.
- `Infrastructure\Http\FaqAdminController`, `AdminGuard` and `config/admin_routes.php`: the administration behind a
  role, in the configured languages — sections and questions, their state and votes, the forms, the buttons that move,
  publish and delete, the totals of votes and of searches without answer —; `Infrastructure\EasyAdmin\FaqAdmin`, the
  links of an EasyAdmin dashboard.
- `Infrastructure\Console\ExportCommand` and `ImportCommand`: `phil:faq:export` and `phil:faq:import`, in YAML.
- `PhilFaqBundle`, its configuration `phil_faq`, the token `phil_faq` among the stateless ones, the limiters
  `phil_faq_votes` and `phil_faq_searches`, the Doctrine mapping and the AssetMapper path; `CsrfProtectionPass` and
  `KitSubdirectoryPass`; the templates and their English and French texts; the Flex recipe.
- The documentation in `doc/`, one file per topic, indexed by the README; `CONTRIBUTING.md`, `SECURITY.md` and
  `CODE_OF_CONDUCT.md`.
