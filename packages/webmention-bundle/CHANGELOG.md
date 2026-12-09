# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/webmention-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## 0.1.0-alpha - 2026-12-09

### Added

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
