# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/api-keys-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.6.0-alpha.

**When upgrading:** if the application registered an exporter or an eraser of its own under the module name `api_keys`,
remove it: phil/privacy-bundle refuses two modules of one name.

### Security

- With `phil/privacy-bundle` 0.6.4 or later, the tokens of a member are part of their access and erasure requests; they
  were missing from both, and an erasure reported done left their names, their last address and tokens that still opened
  the API. The erasure deletes them. See [Personal data](doc/tokens.md#personal-data).

### Added

- The port `OwnerTokens`, which reads and deletes every token of an owner; both stores of the bundle implement it.
- `ScopeVoter` gives the reason of its vote, which the profiler shows: the scope that is missing, or a request that no
  API token authenticates.

### Fixed

- On the members' page, two tokens of the same name no longer have the same "Revoke" button for a screen reader: it also
  reads the creation date and the identifier. A copy of `_tokens.html.twig` takes the new text of the button.

### Changed

- The development requirements accept `phil/api-contract-bundle` 0.4, the minor version its main branch opens, as well
  as 0.3.

## 0.5.0-alpha - 2026-12-29

**When upgrading**: on MySQL and MariaDB, run the migration that the next `doctrine:migrations:diff` writes, which
brings the keys to `utf8mb4_bin` and keeps every row. See [From 0.4 to 0.5](doc/upgrading.md#from-04-to-05). On
PostgreSQL, there is nothing to run.

### Changed

- The development requirements take `phil/rate-limit-bundle` from 0.3.3, its latest security release, and no earlier one.

### Security

- On MySQL and MariaDB, the tokens of `Ann` are no longer listed for `ann`, with their names, their scopes and their
  last use: `owner` set no collation, so that it folded case and accents. `BinaryKeysListener` gives it `utf8mb4_bin`.
  The store compares the length of the owner too, since this collation ignores final spaces.

### Fixed

- On a site that signs its members in by e-mail address and names no `current_member`, creating a token on the members'
  page answered with an error 500. The page now says that the site cannot create it, with the status `422`, and the
  reason is logged as an error. A template of your own reads `unavailable`: see [Upgrading](doc/upgrading.md).
  The bundle now requires `psr/log`.

## 0.4.0-alpha - 2026-12-26

### Security

- A token followed the sign-in identifier of its member: when an e-mail address went to someone else, the former
  holder's token opened the new holder's account. `ApiTokens::create()` and `rotate()` now refuse a member whose
  identifier contains `@`, and `current_member` names the service that gives the members' page a stable one.
- The members' page refuses a request authenticated by an access token, which could create itself a longer-lived token
  with every scope.
- `rotate()` no longer gives a scope the configuration took back: it throws `InvalidTokenValue` and leaves the token as
  it is.
- `revokeAll()` revokes every active token of an owner; it stopped at the 10,000 most recent rows, those already revoked
  included, even when run again.
- The members' page always shows the active tokens: a hundred more recent rows, even revoked, hid them. It says when
  the list is cut.
- A failed fetch of GitHub's keys no longer drops the valid keys already held, which any unsigned request could cause.
- Refuses `phil/usage-meter-bundle` before 0.1.5-alpha, its latest security release, when installed; earlier versions are
  no longer accepted.

### Added

- `Application\Contract\CurrentMember` and the option `current_member`; `ApiTokens::listing()` and its `TokenListing`;
  the security token attribute `_api_token_owner`; the template variable `partial`.

### Changed

- **Breaking**: `ApiTokenRepository` gains `active()`, the tokens of an owner neither revoked nor expired. A store of an
  application implements it. See [Upgrading](doc/upgrading.md).
- **Breaking**: `ApiTokens::REVOKE_ALL_LIMIT` is removed.
- The development requirements accept `phil/rate-limit-bundle` 0.4, the minor version its main branch opens, as well as
  0.2 and 0.3.
- Accepts `phil/safe-http` 0.6, the minor version its main branch opens, as well as 0.5.1.

## 0.3.0-alpha - 2026-12-22

### Changed

- The development requirements take `phil/api-contract` 0.2, the minor version released with it, and no earlier one.
- A test holds the list of the tokens to its number of queries, so that no query is added for each row. The
  development requirements take `phil/dev-tools`, whose `QueryBudget` counts them.
- `ApiTokenRepository` has a new method, `replace()`, the conditional write of a rotation: an application with its own
  store adds it (see [Extension points](doc/extension-points.md)).
- A token rotated with a grace longer than what is left of its life expires a second earlier than it would have.

### Fixed

- The lifetime of a rotated token and the grace of the one it replaces last the time set around a change of time, when
  the clock runs in a timezone that has one: it was an hour off.

### Security

- Two rotations of a token at the same moment no longer give two valid successors. The rotation ends the token by one
  conditional write and saves the successor in the same transaction; the rotation that comes second throws
  `InvalidTokenValue` and gives nothing. A rotation that fails halfway no longer leaves both tokens valid.
- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.

## 0.2.7-alpha - 2026-12-18

### Changed

- The development requirements accept `phil/url` 0.3, the minor version its main branch opens, as well as 0.2.

### Security

- Refuses `symfony/form`, `symfony/routing` and `symfony/validator` before 8.2.2 when installed: the package runs them
  when the application has them, and the security releases of Symfony of 2026-12-16 fix the advisories on the earlier
  versions, which are no longer accepted. The advisories fixed: `symfony/form` `CVE-2026-151734` and `CVE-2026-149616`;
  `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` and `CVE-2026-149621`; `symfony/validator` `CVE-2026-151738`
  (high).

## 0.2.6-alpha - 2026-12-16

### Changed

- The development requirements take `phil/url` 0.2, the minor version published on 2026-12-15, and no earlier one.

### Security

- Requires `symfony/http-foundation`, `symfony/http-kernel`, `symfony/security-core` and `symfony/security-http` 8.2.2:
  the security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer
  accepted. The advisories fixed: `symfony/http-foundation` `CVE-2026-149603` (high), `CVE-2026-149628` (high),
  `CVE-2026-151726` (high), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` and
  `CVE-2026-150267`; `symfony/http-kernel` `CVE-2026-149617` (high), `CVE-2026-149618`, `CVE-2026-149623`,
  `CVE-2026-149630`, `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and `CVE-2026-151743`;
  `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` and `CVE-2026-149627`; `symfony/security-http`
  `CVE-2026-149632` (high), `CVE-2026-149629`, `CVE-2026-151728` and `CVE-2026-151739`.
- Requires `phil/safe-http` 0.5.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.2.5-alpha - 2026-12-15

### Added

- `ScopeCatalogue::role()` and `ScopeCatalogue::ROLE_PREFIX`: the role of a scope, which
  `ApiTokenHandler::scopeRole()` now gives.

### Security

- Two scope names could give the same role: `projects.write`, `projects:write`, `projects_write` and `projects-write`
  all give `ROLE_API_SCOPE_PROJECTS_WRITE`, so that a token holding one passed the `is_granted()` checks of the other.
  The configuration and `ScopeCatalogue` now refuse two scope names of the same role.
- Requires `phil/safe-http` 0.5.0-alpha, released beside this version with its security fixes (credentials kept on the
  first origin across redirects, host lookup bounded by the timeout); earlier versions are no longer accepted.

## 0.2.4-alpha - 2026-12-11

### Changed

- Accepts `phil/safe-http` 0.4, the minor version its main branch opens, as well as 0.3.

## 0.2.3-alpha - 2026-12-08

### Changed

- The development requirements take `phil/url` 0.1.6-alpha, released beside this version; earlier versions are no longer
  accepted.

### Security

- `GitHubSecretScanningController` reads a report with `RequestBody::read()` of phil/safe-http: a `Content-Length` that
  declares more than `LeakReport::MAX_BYTES` is answered `413` before a byte is read and before the signature is
  checked, where the body was read to one byte past the limit first; a body without a length, or longer than its length
  says, is still read to one byte past it and no further. Requires `phil/safe-http` 0.3.0-alpha.

## 0.2.2-alpha - 2026-12-01

### Changed

- Suggests `ext-intl`, with which the translator formats the ICU messages of the labels that follow a count.

### Fixed

- The labels that follow a count (`api_keys.form.days`) are ICU messages of the catalogue `phil_api_keys+intl-icu`,
  given `{count}`: a count of 0 no longer makes the translator throw an `InvalidArgumentException`, which answered 500,
  and French puts 0 and a fraction in the singular, as its plural rules ask. A number is printed in the format of the
  locale (`1,000,000`, `1 000 000`). An application that overrides one of these keys moves it to its own
  `phil_api_keys+intl-icu` catalogue, in ICU MessageFormat.

## 0.2.1-alpha - 2026-11-29

### Security

- `GitHubSecretScanningController` read the whole body before it compared its length with `LeakReport::MAX_BYTES` and
  checked its signature, so that a request without a valid signature could make it hold any body the front server
  let through. It reads the stream to one byte past 1 MiB and no further, answers `413` beyond it, and verifies the
  signature on the bytes received.

### Changed

- The development requirements take `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on
  2026-11-24.
- The development requirements take `phil/rate-limit-bundle` 0.2, and the documentation limits a controller with
  Symfony's `#[RateLimit]`, which names that bundle's limiters.

## 0.2.0-alpha - 2026-11-24

Instants are written and read in UTC, whatever the time zone of the process.

### Changed

- `doctrine/dbal` is required, no longer for development only: the Doctrine store names the types of its parameters.
- Requires the latest minor of each dependency (`doctrine/orm` 3.8, `doctrine/dbal` 4.6, `symfony/service-contracts`
  3.8), and of each development requirement (`doctrine/doctrine-bundle` 3.4, `twig/twig` 3.31,
  `symfony/cache-contracts` 3.8, `symfony/dom-crawler` 8.2, …).

### Security

- The instants of `phil_api_token` — creation, expiry, last use, revocation — are written and read in UTC, whatever
  the time zone of the PHP process, as `datetime_utc_immutable`, and the last use and the purge pass their instants with
  the same type: a web server, a command and a worker in different time zones read the same instant, and an expired
  token can no longer be accepted for a few hours. The SQL type does not change; a database written outside UTC is
  converted once ([Upgrading from 0.1](doc/installation.md#upgrading-from-01)).

## 0.1.0-alpha - 2026-11-20

### Added

- `Domain\Token\TokenFormat`: tokens written `<prefix>_<id>_<secret><checksum>` — a configurable prefix for secret
  scanners, a 12-character identifier, a 32-character secret drawn without bias by `random_int()` from the secure source
  of `random_bytes()`, a 6-character CRC-32 checksum that refuses a mistyped token offline —, read back strictly by
  length, prefix, separators, characters and checksum; `PresentedToken`, which prints as its identifier and refuses
  serialization; `MalformedToken`, whose message never repeats the text; a fuzz target of the reader.
- `Domain\Token\TokenOwner`, who a token acts for: a type — `user` for a member, or another the configuration
  declares, such as `organization` or `application` — and an identifier.
- `Domain\Model\ApiToken`, the row of the table `phil_api_token`: owner type and owner, name, scopes, the keyed hash of the secret,
  creation, required expiry, last use with an anonymized address, revocation; `InvalidTokenValue`.
  `Domain\Contract\ApiTokenRepository`, with a Doctrine store — the last use and the purge written by single
  statements that flush nothing else — and a store in memory, emptied between requests by `kernel.reset`.
- `Application\TokenHasher`, the HMAC-SHA-256 of the identifier and the secret under a key of at least 32 bytes,
  written `$hmac-sha256$v=1$<Base64>` so that it names its algorithm and version, compared in constant time; the key
  rotates, `hash_key` an ordered list whose first key hashes new tokens and whose others, up to seven, still verify the
  tokens issued under them, every key computed whichever matches; `Application\OwnerTypes`, the owner types of
  `owner_types` and the scopes each may hold;
  `Application\ScopeCatalogue` and `ScopeDefinition`, the scopes declared in configuration with their descriptions and
  translatable labels; `UnknownScope`.
- `Application\ApiTokens`: create a token for a member or a typed owner, within the scopes of its type, shown once as
  an `IssuedToken`, find, get by owner, revoke, revoke every active token of an owner, rotate with an optional grace, purge past a retention, verify a presented token — its use written at most once per throttle
  interval, the client's address kept only through a `ClientAddressAnonymizer` —, and revoke a token reported leaked;
  `InvalidCredentials` with its `CredentialFailure`, `TokenNotFound`. The events `TokenCreated`, `TokenRevoked`,
  `TokenUsed` and `TokenLeaked` carry the token's identifier only.
- `Infrastructure\Security\ApiTokenHandler`, the token handler of Symfony's `access_token` authenticator, which gives
  the entry point, the challenge of RFC 6750 and the plain text `401`; a typed owner loaded by the user provider of its
  type, through `phil_api_keys.owner_providers`; `phil_api_keys.token_extractor` for
  `Authorization: Bearer` or another header; `TokenAuthenticationListener`, the scopes as `ROLE_API_SCOPE_*` roles,
  the token's identifier and its owner type on the security token and the request; `ProblemErrorResponder`, the `401` as problem details
  with `phil/api-contract-bundle`, an entry point and a failure handler. `ScopeVoter` (`API_SCOPE`) and
  `#[RequiresScope]`, answered `401` without authentication and `403` with the `insufficient_scope` challenge.
- `Infrastructure\SecretScanning\GitHub`: the endpoint of GitHub's secret scanning partner program, disabled by
  default, `GitHubSecretScanningController` and its route — the ECDSA signature verified before the body is read, each
  token of the application revoked, the matches labelled by the SHA-256 of their token —; `GitHubPublicKeys`, GitHub's
  keys in a cache pool, fetched again at most once per interval; `LeakReport` and `UnreadableReport`; two fuzz targets.
- `Infrastructure\RateLimit\TokenKey`, the key strategy of `phil/rate-limit-bundle` by token, for its limiters and those
  that count on a meter of `phil/usage-meter-bundle`;
  `Infrastructure\IpAnonymizer\AnonymizedClientAddress`, the address of the last use through `phil/ip-anonymizer`.
- The commands `phil:api-keys:create`, `phil:api-keys:list`, `phil:api-keys:revoke` and `phil:api-keys:purge-expired`,
  with `--owner-type` for typed owners and `--owner` to revoke every token of an owner.
- The members' page, and the page of another owner's tokens for those the application's voters grant
  `PHIL_API_KEYS_MANAGE` on that owner: `CreateTokenType`, offering the scopes of the owner type, `TokenPageController`
  with its routes, the templates `tokens.html.twig` and
  `_tokens.html.twig` in classless HTML for phil-ux, CSRF on creation and revocation, `Cache-Control: no-store`; the
  translations in English and French.
- The configuration `phil_api_keys` and its wiring, the Doctrine mapping prepended; a benchmark of the authenticator.
- The Flex recipe in `recipe/0.1`: the bundle registered, `config/packages/phil_api_keys.yaml` with the prefix and
  the key of the hashes read from `API_KEYS_HASH_KEY`, that variable added to `.env`.
- The documentation in `doc/`, one file per topic, indexed by the README.
