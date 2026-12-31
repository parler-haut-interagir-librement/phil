# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/webmention-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.3.0-alpha.

The [upgrade notes](UPGRADE.md) give the steps.

### Added

- With `phil/privacy-bundle` 0.6.4 or later, the mentions of a person are part of the access and erasure requests, by
  the address of their pages: their name, address and excerpt stayed whatever they asked. `MentionSubjects`, named in
  `privacy.subjects`, gives the addresses of a member. See [Privacy requests](doc/privacy.md).

### Security

- A verification no longer undoes what a moderator did while the source was read: the mention is read again, locked,
  before it is written. One refused meanwhile stays refused, and one erased meanwhile stays erased, where its author's
  name and excerpt came back. A mention sent again at that moment no longer brings the former copy back either.
- A refused mention stays refused when its source no longer answers, is deleted or loses its link: it became rejected or
  gone, was purged, and could be shown when the link came back. Once the page no longer links, only the source and the
  target are kept.
- The comment of a withdrawn reply is deleted even when its page no longer takes comments; it stayed online, and its
  link was lost. A reply whose parent arrives is no longer copied twice when the policy refuses to move it.

- A source page that gives a date outside the years 1 to 9999, as `0000-00-00`, no longer breaks the reading of its
  mention, and with it the pages, the queue and the purge that list it. A mention kept so before is read without date.

### Fixed

- On MySQL and MariaDB, saving a mention that did not change, as approving it twice does, no longer fails with a
  duplicate key.
- A reply verified in the same pass as its parent keeps the link to its new comment.

### Changed

- **Break**: a `MentionStore` of the application adds `change()` and `after()`; its `remove()` answers the mention
  erased, and its `admit()` makes due the mention as it holds it. `Verifier::verify()` no longer adds a mention the
  store does not have.
- Accepts `phil/comments-bundle` 0.5, the minor version its main branch opens, as well as 0.4.

## 0.2.1-alpha - 2026-12-29

### Security

- Refuses `phil/moderation-bundle` before 0.6.0-alpha when installed, where MySQL let a member out of the sandbox with
  another; earlier versions are no longer accepted.

## 0.2.0-alpha - 2026-12-26

The [upgrade notes](UPGRADE.md) give the steps.

### Changed

- The development requirements take `phil/comments-bundle` 0.4 and `phil/moderation-bundle` 0.5, the minor versions
  their main branches open, and no earlier ones.
- The development requirements name `ext-pdo_sqlite`, which the tests of the store use.

### Security

- A page whose tree would take too much memory or time is no longer parsed, as `HtmlGuard` of `phil/safe-http`
  0.6.0-alpha, now required, tells before: a source is then one that does not answer, a target names no endpoint by its
  elements, a content names no target. Anyone could send one mention from a page of 9 KiB, 250 formatting elements left
  open before 1,700 paragraphs, that took 180 MiB: `phil:webmention:verify` died on it at each run, no later mention was
  verified, and the endpoint answered `429` to everyone once the queue was full.
- A verification that kills its process no longer stops the queue: `MentionStore::attempt()` writes that it starts, before
  the source is read. The mention passes behind the others, and after three interrupted verifications it is rejected, or
  kept as it was when verified before, without reading its source again. A mention another process has been verifying
  for less than 5 minutes is left to it.
- The ceiling of the queue, `max_due`, holds when several mentions come at once: `DbalMentionStore::admit()` takes an
  advisory lock of the database first, `pg_advisory_xact_lock` on PostgreSQL, `GET_LOCK` on MySQL and MariaDB. On
  PostgreSQL, two requests could each count the queue before the other was committed, and a flood went past it. A
  lock MySQL does not give within 5 seconds answers `429`, as a full queue does.

### Added

- The columns `attempts` and `attempted_at` of `phil_webmention_mentions`: the application generates their migration.
- `MentionStore::attempt()`, which a store of the application implements; `UnreadablePage`, thrown by `SourcePage::of()`.

## 0.1.0-alpha - 2026-12-18

### Added

- Threads of replies: `SourcePage` reads the parent of an h-entry, its first `u-in-reply-to` that is neither the
  target nor the page itself, kept as `Mention::$replyTo`; an entry that answers another page is a reply.
  `Mentions::threadsFor()` gives the shown mentions as `MentionThread`s, rebuilt at each call, so that a reply received
  before its parent joins it once the parent is shown; each mention appears once, even in a cycle.
- `phil:webmention:purge` and `Retention`: the rejected and gone mentions erased once their last verification is older
  than `retention_days` (30 by default), as the Quebec Law 25 asks; `MentionStore::purge()`,
  `MentionStatus::isDiscarded()`, `Mention::settledAt()`.
- `MentionHeld`, `MentionShown` and `MentionWithdrawn`, told by `Verifier` and `Mentions` through `MentionEvents` when a
  change of status crosses a line.
- With `phil/moderation-bundle` registered, the held mentions wait in its queue as the target `webmention`
  (`MentionTarget`, `QueueHeldMention`); its decisions show or refuse them.
- With `phil/comments-bundle` registered and `comments.subjects` naming a `CommentSubjects`, the shown replies become
  comments of the page's resource (`RepliesAsComments`, `CommentLink`), a reply to a reply in its parent's thread,
  moved there when the parent arrives after it, deleted when withdrawn; `MentionAuthors` names their authors.
- The endpoint, route `phil_webmention_receive`: `source` and `target` form-encoded in 8 KiB at most, answered `202`,
  `400`, `413`, `415` or `429` with `Retry-After`; `Receiver`, which checks the request — a public source, a target of
  the `TargetPolicy`, two different pages — and keeps the mention due, a pair sent again made due again, up to
  `max_due`; `AdvertiseListener`, which names the endpoint by a `Link` header on the HTML pages of `hosts`.
- `Verifier` and `phil:webmention:verify`: each source read through `phil/safe-http` (public addresses, time, bytes and
  redirects bounded); `410` makes the mention gone, another error keeps a verified mention and rejects a new one, a
  source without a link to the target rejects it or makes it gone; `SourcePage` reads the links of HTML by PHP's HTML5
  parser, and plain text, and the first h-entry for its kind (reply, like, repost, bookmark), its `p-author`, an
  excerpt of 500 characters and its `dt-published`.
- `Mention`, `MentionStatus`, `MentionKind`, `Author` and `Text`: a mention's transitions, a moderator's decision kept by
  later verifications, every text of another site made safe and bounded, no photo kept; `MentionRefused` and
  `InvalidStoredMention` under `WebmentionException`.
- `ApprovalPolicy` with `TrustedSources` (`trusted_sources`, `approve_all`), `TargetPolicy` with `HostTargetPolicy`
  (`hosts`), and `Mentions`: the mentions shown beside a page, those held, `decide()` and `forget()`.
- `EndpointDiscovery` (the `Link` header, then the first `link` or `a` element, resolved against the address that
  answered, public only), `LinkHeader`, and `Sender`: `send()`, `sendFor()` with the previous version of a content, and
  `targets()`, bounded by `max_targets`.
- `Domain\Contract\MentionStore`, with `DbalMentionStore` on one table (`MentionTables`, added to the schema the ORM
  generates by `MentionSchemaListener`) and `InMemoryMentionStore`.
- The configuration `hosts`, `trusted_sources`, `approve_all`, `max_due`, `max_targets`, `advertise`, `user_agent`,
  `timeout`, `max_bytes`, `store` and `connection`.
- The fuzz targets `webmention-link-header` and `webmention-source-page`.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- The Flex recipe in `recipe/0.1`: the bundle registered, `config/packages/phil_webmention.yaml` with its hosts
  commented, and the route of the endpoint in `config/routes/phil_webmention.yaml`.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.

### Changed

- `Verifier` and `Mentions` take a `MentionEvents`, and `MentionStore` gains `purge()`: a store of an application
  implements it.
- Accepts `phil/safe-http` 0.4, the minor version its main branch opens, as well as 0.3.
- Requires `phil/safe-http` 0.5 and `phil/url` 0.2, the minor versions published on 2026-12-15, and no earlier ones.
- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.2.

### Security

- The approval policy now judges the address that answered too: a mention whose source redirects to another address is
  approved at once only if the policy approves a mention sent from that address, so that a trusted domain redirecting
  elsewhere no longer shows another site's words unmoderated (audit P-12).
- A new mention is admitted in one operation that checks the queue and writes it: mentions sent at the same time can
  no longer push the mentions due past `max_due` (audit P-99). `MentionStore::admit()` is new: a store of the
  application implements it.
- Requires `symfony/http-foundation`, `symfony/http-kernel` and `symfony/routing` 8.2.2: the security releases of
  Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted. The advisories fixed:
  `symfony/http-foundation` `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`;
  `symfony/http-kernel` `CVE-2026-149617` (high), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and `CVE-2026-151743`; `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` and `CVE-2026-149621`.
