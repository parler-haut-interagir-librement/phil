# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/comments-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.5.0-alpha.

**When upgrading**: run the migration that the next `doctrine:migrations:diff` writes, which adds `edited_by` and the
number of the text to the comments, and the table `phil_record_version`; every row is kept. See
[Upgrading from 0.4](doc/installation.md#upgrading-from-04).

### Added

- Each edit of a comment keeps the text it replaces, with its author and its date; it was lost, only the date of the
  edit remained. `Comments::history()` and the endpoint `GET /comments/{comment}/history` give the former texts to the
  author and the moderators only.
- A correction by the author within five minutes, before anyone else commented, leaves neither a former text nor the
  mention of an edit; `correction_seconds` sets the time.
- `Comment::editedBy()` names who last changed the text.
- `MemberComments` exports what a member wrote, former texts included, and hands it over to `stand_in` when their
  account is erased; `privacy: true` registers `CommentsPrivacy`, which answers the erasure and access requests of
  `phil/privacy-bundle`. The comments were missing from both.

### Changed

- **Break**: `Comment::edit()` takes who edits, and tells whether the text changed. A `CommentRepository` of the
  application adds `edit()`, `formerTexts()`, `by()` and `reassign()`, and deletes the former texts in `remove()`; a
  `ThreadRepository` adds `by()` and `reassign()`.
- Requires `phil/doctrine-behaviours`, whose versions hold the former texts.

### Fixed

- The stylesheet read three tokens `phil/ux-css` does not declare, and so kept its own colours whatever those of the site.
  It reads the declared ones: `--phil-color-brand-fill-loud` for the accent, `--phil-color-warning-fill-quiet` for the
  text commented on and `--phil-color-warning-border-quiet` for that of the open thread.

## 0.4.1-alpha - 2026-12-26

### Changed

- Accepts `phil/ujo` 0.4, the minor version its main branch opens, as well as 0.3.
- The development requirements name `phil/bench`, which runs the benchmarks.

## 0.4.0-alpha - 2026-12-22

### Added

- `user_blocks` names the `UserBlocks` service of `phil/user-blocks`: a member no longer replies in a thread opened by
  a member who blocks them, or whom they block, refused like any other refusal of the policy. The port is
  `Application\Interactions`, every reply allowed by `AllInteractions` without it.

### Changed

- The delete button takes the `danger` variant of the new Button of `phil/ux-kit-bundle`, which replaces
  `destructive`; the notice asking to sign in, rendered with the page, no longer has a live role.
- A test holds the threads of a page to their number of queries, so that no query is added for each row. The
  development requirements take `phil/dev-tools`, whose `QueryBudget` counts them.

### Security

- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.

## 0.3.3-alpha - 2026-12-18

### Changed

- The development requirements take `phil/ux-kit-bundle`, the new name of `phil/ux-kit`, which the suggestions name too.

### Security

- Refuses `symfony/routing` before 8.2.2 when installed: the package runs it when the application has it, and the
  security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted.
  The advisories fixed: `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` and `CVE-2026-149621`.
- Requires `phil/ujo` 0.3.0-alpha, its latest security release; earlier versions are no longer accepted.

## 0.3.2-alpha - 2026-12-16

### Changed

- Requires `phil/ujo` 0.2, the minor version published on 2026-12-15, and no earlier one.

### Security

- Requires `symfony/http-foundation` 8.2.2: the security releases of Symfony of 2026-12-16 fix the advisories on the
  earlier versions, which are no longer accepted. The advisories fixed: `symfony/http-foundation` `CVE-2026-149603`
  (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`,
  `CVE-2026-151222` and `CVE-2026-150267`.

## 0.3.1-alpha - 2026-12-11

### Security

- Requires Symfony UX 3.9 (`symfony/ux-twig-component`), for its hardening of the requests the components answer;
  earlier versions are no longer accepted.

### Changed

- Requires the latest minor of each dependency (`doctrine/orm` 3.8, `doctrine/dbal` 4.6, `symfony/service-contracts`
  3.8), and of each development requirement (`doctrine/doctrine-bundle` 3.4, `twig/twig` 3.31,
  `symfony/ux-twig-component` 3.8, `phil/ux-kit` 0.5, …).
- The development requirements take `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on
  2026-11-24.

## 0.3.0-alpha - 2026-11-18

The subjects, authors and identifiers of the threads and comments compare byte by
byte on MySQL and MariaDB. See [Upgrading from 0.2](doc/installation.md#upgrading-from-02).

### Added

- `Infrastructure\Doctrine\BinaryKeysListener`, on the ORM's `loadClassMetadata` event, and its `FIELDS`: the fields of
  the bundle's entities that compare byte by byte on MySQL and MariaDB.

### Changed

- On MySQL and MariaDB, `id`, `subject`, `author` and `resolved_by` of `phil_comment_thread` and `id`, `thread` and
  `author` of `phil_comment` take the `utf8mb4` character set and the `utf8mb4_bin` collation in the schema the ORM
  generates, through `Infrastructure\Doctrine\BinaryKeysListener`, registered with the Doctrine store. PostgreSQL and
  SQLite keep their default, which compares bytes already.

### Security

- Under the default case-insensitive collation of MySQL and MariaDB, the threads and comments of the subject
  `post:Abc` were shown under `post:abc`, whose readers may not be allowed to read the first.

## 0.2.1-alpha - 2026-11-15

### Added

- The controller's label `decided`, in English and French, which `messages` may replace.

### Fixed

- The controller answers a decision on a suggestion that came second, a `409` whose body names the error `decided`, by
  *This suggestion has already been decided.* in the panel's live region, then loads the threads again so that the
  reader sees the decision that was kept; any other `409` still says *The request failed.*, without a reload.

## 0.2.0-alpha - 2026-11-14

### Added

- `SuggestionDecided`: a decision on a suggestion that comes second, answered `409` with the error `decided` by the
  endpoints.

### Changed

- `ThreadRepository::decide()` added to the interface: keeps a decision on a suggestion only while the stored one is
  still pending; `DoctrineThreadRepository` claims it by an `UPDATE … WHERE suggestion_state = 'pending'` in the
  transaction of the flush and detaches a thread that loses, its entity manager left open; `InMemoryThreadRepository`
  keeps the same rule. A store of the application must implement it.

### Fixed

- Two decisions on the same suggestion, `accept()`, `reject()` or `applySuggestion()`, no longer both succeed with the
  last one written: the first is kept, the second throws `SuggestionDecided`.

## 0.1.0-alpha - 2026-11-13

### Added

- `Anchor`: where a passage is — a block, the path of a field in its data and character offsets in the field's text,
  or a plain text — with the passage itself and up to 32 characters of context on each side; `InvalidComment` for
  what an anchor, a thread or a comment cannot be made of, and `CommentsException` for every exception of the bundle.
- `Thread` and `Comment`: a discussion about a passage or about the whole page, open or resolved, attached or orphaned,
  with a suggested replacement — on a passage only — pending, accepted or rejected, and its plain-text comments; authors
  and actors named by stable identifiers, an identifier holding `@` refused through `Member`; mapped for Doctrine as the
  tables `phil_comment_thread` and `phil_comment`; `Suggestion`, `ThreadStatus` and `SuggestionState`.
- `Passage` and `InlineHtml`: the texts where passages are searched, the text of inline HTML as a browser reads it,
  and a passage of it replaced with every tag kept.
- `Reanchoring`: a passage found again by its exact text in changed texts — its field first, then its block, then
  another occurrence of the same words; then by its context; then by its old place, deterministically —, or gone;
  contexts compared byte by byte, so that a field where the passage occurs everywhere costs a time bounded by its
  length; `AnchoringBench` and the fuzz target `reanchoring`.
- `Comments`: threads opened on a passage or, with `openOnPage`, on the whole page, answered, edited, deleted,
  resolved, reopened, their suggestions accepted, rejected or applied to a UJO document, and moved with their passages
  by `reanchor`, `reanchorDocument` and `reanchorText`, which leave the page's threads alone; `CommentWritten` and
  `CommentDeleted`, told to the event dispatcher when one is given;
  `Discussion`; `CommentPolicy` and `DefaultCommentPolicy`; `AuthorProvider` and `AuthorDirectory`; `NotFound` and
  `CommentRefused`.
- `UjoPassages`: the texts of a UJO document by block and path, inline HTML or plain source, and a passage replaced
  in it.
- `ThreadRepository` and `CommentRepository`; `DoctrineThreadRepository` and `DoctrineCommentRepository`, on the entity
  manager; `InMemoryThreadRepository` and `InMemoryCommentRepository`, for tests, tagged `kernel.reset` and emptied
  between requests.
- `PhilCommentsBundle`, configured under `phil_comments`: `store`, `entity_manager`, `author_provider`, `policy`,
  `author_directory`, `aria_roles` and `kit_subdirectory`; the tables mapped for Doctrine; the controller's CSRF token
  added to the stateless ones of FrameworkBundle, and `CsrfProtectionPass`, which stops the container with a message
  when `framework.csrf_protection` is false; the controller and the stylesheet mapped in the extension of
  AssetMapperBundle when it is enabled.
- `CommentsController`, `CommentsRequest`, `DiscussionJson`, `Routes` and the routes in `config/routes.php`: list,
  open, reply, resolve, reopen, accept, reject, edit and delete, each for the controller's own header, the browser's
  `Sec-Fetch-Site`, Symfony's stateless CSRF check of the token `phil_comments` on each `POST` (the list, a `GET`,
  carries none), an author and the application's policy.
- `ClientConfig`: the controller's configuration for one resource and one viewer, with the name of its CSRF cookie,
  whether the panel offers to comment on the whole page and, with `phil/mentions-bundle` enabled, the address of the
  member search, and whether the roles of WAI-ARIA 1.3 are written; `open` with no anchor, for a thread on the whole
  page.
- `PageCommentsComponent`, the Twig component `PhilComments:Page`: the comments on a whole page drawn by the server
  with the recipes of the PHIL UX kit — `Alert`, `Badge`, `Button`, `Card`, `Field`, `Textarea` —, found under the
  Toolkit's subdirectory (`KitComponents`, `KitSubdirectoryPass`); `PageController`, `PageForm` and the route in
  `config/page_routes.php`: plain forms that open, reply, edit, delete, resolve and reopen without JavaScript, at a
  signed address, under the stateless CSRF check and the application's policy, back to the page or to
  `stopped.html.twig`, which keeps the text sent; their labels in English and French, domain `phil_comments`.
- The `comments` Stimulus controller: a selection in one field of the block editor offers to comment or suggest,
  threads listed beside the editor in the order of their passages, passages highlighted through the CSS Custom
  Highlight API and followed as the writer types, orphaned threads said so, the comments on the whole page and their
  form, on a page with or without an editor, replies, resolve and reopen, edit and delete, suggestions accepted
  into the editor, labels in English and French, a new CSRF token with each `POST`, the roles `comment` and
  `suggestion` of WAI-ARIA 1.3 and `aria-details` from a passage to its comments when asked; fetched lazily; its
  modules — passages,
  requests, the double-submitted token, the panel's elements, labels — and
  the tests of the pure ones under Node's test runner.
- The text areas of the panel and of the page with the `@` autocomplete of `phil/mentions-bundle`, when its member
  search is known.
- The stylesheet `comments.css`, on custom properties that follow PHIL UX or the page's own colours.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
