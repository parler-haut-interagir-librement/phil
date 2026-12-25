# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/lti-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.3.4-alpha.

### Changed

- Accepts `phil/safe-http` 0.6, the minor version its main branch opens, as well as 0.5.1.

### Security

- Requires `phil/lti` 0.3.4-alpha, its latest security release; earlier versions are no longer accepted.
- The development requirements take `web-token/jwt-library` 4.3.1, the security release `phil/lti` requires already; the
  4.2 versions are no longer accepted.

## 0.3.3-alpha - 2026-12-22

### Changed

- The button of the form post takes the default variant of the new `Button` of `phil/ux-kit-bundle`, `primary`.

### Fixed

- The skew of the command that repairs the dates of scores lasts the time set around a change of time, when the clock
  runs in a timezone that has one: it was an hour off.

### Security

- Requires `phil/lti` 0.3.3-alpha, released beside this version, which sends the access token of a platform only to the
  origins the launch gave; earlier versions are no longer accepted.
- Requires `twig/twig` 3.32.1: the security release of Twig of 2026-12-21 fixes the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`, `CVE-2026-156285` and
  `CVE-2026-156286`.

## 0.3.2-alpha - 2026-12-18

### Changed

- The development requirements take `phil/ux-kit-bundle`, the new name of `phil/ux-kit`.
- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.1.6 and 0.2.

## 0.3.1-alpha - 2026-12-16

### Security

- Requires `symfony/http-foundation`, `symfony/routing`, `symfony/security-core` and `symfony/security-http` 8.2.2: the
  security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted.
  The advisories fixed: `symfony/http-foundation` `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726`
  (high), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`;
  `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` and `CVE-2026-149621`; `symfony/security-core`
  `CVE-2026-149612`, `CVE-2026-151742` and `CVE-2026-149627`; `symfony/security-http` `CVE-2026-149632` (high),
  `CVE-2026-149629`, `CVE-2026-151728` and `CVE-2026-151739`.
- Requires `phil/safe-http` 0.5.1-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/lti` 0.3.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.3.0-alpha - 2026-12-15

### Security

- A launch is bound to the browser that started its login (audit P-11): the login route gives the browser the binding
  of the state in a cookie `__Host-phil_lti_…` of its own — `Secure`, `HttpOnly`, `SameSite=None`, `Partitioned`,
  until the state expires —, and `LtiLaunchAuthenticator` hands it to `LaunchValidator`. A launch posted from a browser
  that did not start the login is refused with 401; the launch route removes the cookie of the state it took. In a
  frame, a browser that refuses even partitioned cookies has its launches refused: open the tool in a window there.
  `DbalLoginStates` keeps a state by the HMAC-SHA-256 of the state under its binding, in the same column: the states
  saved before the upgrade are no longer found, and expire within `tool.state_lifetime`.
- The services of the platform refuse with 400 a score dated more than `platform.score_clock_skew` seconds after the
  platform's clock, 300 by default (audit P-53). `phil:lti:clamp-scores` dates now the scores of that kind kept before
  the upgrade, so that the tools can correct them again: run it once.
- The services of the platform read the body of a call one byte past its 64 KiB at most, and refuse a longer one
  without holding it whole (audit P-61); the body was read whole before its length was checked.
- Requires `phil/safe-http` 0.5.0-alpha, released beside this version with its security fixes (credentials kept on the
  first origin across redirects, host lookup bounded by the timeout); earlier versions are no longer accepted.
- Requires `phil/lti` 0.3.0-alpha, released beside this version with its security fixes (audits P-11, P-53, P-61);
  earlier versions are no longer accepted.

### Added

- `platform.score_clock_skew`, 0 to 86,400 seconds, and the command `phil:lti:clamp-scores`.

### Changed

- Requires the browser binding and the clock of the Assignment and Grade Services of `phil/lti` 0.3.0-alpha, released
  beside this version.
- Accepts `phil/url` 0.2, the minor version its main branch opens, as well as 0.1.6.

## 0.2.4-alpha - 2026-12-11

### Security

- Requires Symfony UX 3.9 (`symfony/ux-twig-component`), for its hardening of the requests the components answer;
  earlier versions are no longer accepted.

### Changed

- Accepts `phil/safe-http` 0.4, the minor version its main branch opens, as well as 0.3.

## 0.2.3-alpha - 2026-12-08

### Changed

- `ScorePublisher::publish()` identifies a pending score by a UUID v7 from `symfony/uid`, now required, in lowercase
  RFC 9562 form (36 characters, ordered by creation time) instead of 32 random hexadecimal digits; the `id` column of
  the pending scores already holds 64.

- Requires `phil/safe-http` 0.3.0-alpha and `phil/url` 0.1.6-alpha, released beside this version; earlier versions are
  no longer accepted.

### Security

- Requires `web-token/jwt-library` 4.2.10 or later in 4.2, or 4.3.1 or later, which fix three advisories: ECDH-SS no
  longer reads an RSA private key of a key set as an elliptic curve scalar, PS256, PS384, PS512, RSA-OAEP and RSA1_5 no
  longer cost seconds without GMP, and the shared headers of a JSON JWE are no longer processed again for each
  recipient; earlier versions, and 4.3.0, are no longer accepted.
- Requires `phil/lti` 0.2.3-alpha, which requires `web-token/jwt-library` 4.3.1 or later, the release that fixes three
  advisories; earlier versions are no longer accepted.

## 0.2.2-alpha - 2026-12-01

### Security

- Requires `phil/lti` 0.2.2-alpha, which no longer accepts the vulnerable versions of its own dependencies; earlier
  versions are no longer accepted.
- Requires `phil/safe-http` 0.2.5-alpha, which refuses a redirect from HTTPS to HTTP and keeps the secrets of an address
  out of its error messages, and no longer accepts the vulnerable versions of its own dependencies; earlier versions are
  no longer accepted.

## 0.2.1-alpha - 2026-11-25

### Changed

- Requires the latest minor of each dependency (`doctrine/dbal` 4.6, `twig/twig` 3.31, `symfony/service-contracts`
  3.8), and of each development requirement (`doctrine/orm` 3.8, `doctrine/doctrine-bundle` 3.4,
  `symfony/ux-twig-component` 3.8, `symfony/dom-crawler` 8.2).

### Security

- Requires `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on 2026-11-24.

## 0.2.0-alpha - 2026-11-17

The ports `PendingScores` and `DeepLinkingReturns` change or appear, the schema gains a
table and four columns, and it requires `phil/lti` 0.2.

### Added

- `DeepLinkingHandler`, the port `DeepLinkingReturns` with `DbalDeepLinkingReturns` and `InMemoryDeepLinkingReturns`,
  and `StoredDeepLinkingReturn`: a verified deep linking response is kept, for `platform.deep_linking_retention`
  seconds, before `DeepLinkingReturned` tells the application, then marked handled; `DeepLinkingHandler::resume()` and
  `phil:lti:resume-deep-linking` tell it again from the claims kept, without the token, whose nonce stays used once.
- `DeepLinkingReturned::$key`, the stable key of the response, and `DeepLinkingReturned::$resumed`.
- `ScorePublisher::recover()` and `phil:lti:recover-scores`: the scores whose message the bus never took — or, without
  a bus, that the platform could not take yet — are claimed and sent again after a delay, idempotently.
- The event `ScoreRefused` and the configuration `tool.refused_score_retention`: a score the platform refused for good
  is kept as refused, with its reason, and `phil:lti:purge` removes it after the retention, writing its identifier,
  platform, client, moment and reason as the last trace.
- `ScorePublisher::isFinal()`, the failures the platform will repeat.
- The table `deep_linking` and the columns `dispatched_at`, `claimed_at`, `refused_at` and `refusal` of
  `pending_score`, with two indexes.

### Changed

- `PendingScores` gains `markDispatched()`, `markRefused()`, `claim()` and `refused()`, and `PendingScore` its
  `dispatchedAt`, `refusedAt` and `refusal`; a store of the application's own implements them.
- `ScorePublisher::publish()` records that the bus took the message, and gives the identifier of the score when the
  transport refuses it, leaving it to the recovery; a score of a platform no longer registered, or refused for good, is
  marked refused instead of being deleted, and never sent again.
- `PublishScoreHandler` reads the failures that are final from `ScorePublisher::isFinal()`.
- `DbalScoreStore::record()` keeps a score by a write guarded by the moment kept, an insert, and the guarded write
  again when another write inserted first, so that a score never replaces a more recent one on SQLite, MySQL, MariaDB
  and PostgreSQL; it answers whether it kept the score, and a stale score answers 409.
- `AgsController::lineItems()` always writes the `next` link when there is a next page, from the limit the page was cut
  at: also without a `limit`, and with a `limit` beyond 1,000.
- `PlatformLaunchController` hands a verified deep linking response to `DeepLinkingHandler`.
- `phil:lti:schema` adds to the tables there the columns and indexes they lack, besides creating the tables missing;
  `phil:lti:purge` also removes the deep linking responses expired and the scores refused beyond the retention.
- It requires `phil/lti` 0.2.
- `FormPostResponder` draws a nonce for each response, allows it alone in the `script-src` of the page's policy, and
  gives it to the template as `csp_nonce`; `@PhilLti/form_post.html.twig` posts its form by an inline script of its
  new block `auto_submit` under that nonce, without the application's importmap. The Stimulus controller `auto-submit`
  leaves alone a form already sent, marked `data-phil-lti-submitted`.

### Fixed

- A score sent with a token of the `score` scope alone, as `AgsClient::publishScore()` asks for, is answered 204: the
  line item of `ScoreReceived` is read from the store, where `AgsController::scores()` asked for the line item scopes,
  answered with an error once the score was kept, and left the tool to keep the score as pending.
- The page that posts a launch or a deep linking response submits itself without the application's scripts: its
  Stimulus controller never started, since the template loads no importmap, and the page stayed on its message.

## 0.1.0-alpha - 2026-11-15

### Added

- `PhilLtiBundle` and its configuration `phil_lti`: the store, `dbal` or `memory`, the connection, the table prefix, the
  clock, the cache, the HTTP client under the `phil/safe-http` clients, the Messenger bus, development addresses on
  `localhost`, the subdirectory of the kit, the keys, the tool and its platforms, the platform, its issuer, token endpoint and tools; checked when the
  container is built.
- The tool: `ToolController` with the routes of the login initiation and of the launch, `LtiLaunchAuthenticator`, which
  turns a verified launch into an `LtiToken` carrying it, `LtiUser` and `LtiUserProvider` for a user that lives in the
  session, the port `LaunchUsers` for the application's accounts, the event `LaunchReceived`.
- Scores of the tool: `ScorePublisher`, the port `PendingScores` with `DbalPendingScores` and `InMemoryPendingScores`,
  the message `PublishScore` carrying an identifier only, `PublishScoreHandler`, which does not retry a refusal the
  platform will repeat, and the event `ScorePublished`.
- The platform: `PlatformLaunchController` with the authorization endpoint and the Deep Linking return, the port
  `LaunchMessages`, `TokenController`, `AgsController`, `NrpsController`, `ServiceResponses`, `PlatformUrls`, the events
  `DeepLinkingReturned`, `LineItemSaved`, `LineItemDeleted` and `ScoreReceived`, and an empty roster until the
  application gives its own.
- `JwksController`, the key set route, and `FormPostResponder`, the page whose form posts a launch or a Deep Linking
  response, never cached, framed only by the origin it posts to, without referrer.
- The stores on Doctrine DBAL: `LtiTables`, `DbalNonces`, `DbalLoginStates`, `DbalAccessTokens`, `DbalLineItemStore`,
  `DbalScoreStore`, `DbalPendingScores` and `DbalKeyStore`; `LtiSchemaListener`, `phil:lti:schema` and `phil:lti:purge`.
- Keys: `DbalKeyStore`, which makes a first key, rotates and prunes, the port `KeySealer` and `KeyManagementSealer` over
  Symfony's KeyManagement, `phil:lti:rotate-keys`; keys from the environment through `Registrations::keys()`; every key
  opened is a JSON Web Key of `web-token/jwt-library`, of 2048 to 8192 bits.
- The services `phil_lti.service_http_client` and `phil_lti.key_set_http_client`, the `SafeHttpClient` of
  `phil/safe-http` that every outbound request goes through.
- The template `@PhilLti/form_post.html.twig` with the recipe `Button` of the kit, `KitComponents`, `LtiExtension` and
  `phil_lti_kit()`, the Stimulus controller `auto-submit` served by AssetMapper, the template
  `@PhilLti/deep_linking_returned.html.twig`, and the translations `phil_lti` in English and French.
- The routes in `config/routes/`: `tool.php`, `platform.php` and `jwks.php`.
- Tests on SQLite, MySQL 8.4 and PostgreSQL 17, a test application that launches itself, and the Flex recipe in
  `recipe/0.1`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
