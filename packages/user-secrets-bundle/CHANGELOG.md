# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/user-secrets-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.4.0-alpha.

### Security

- The documentation stored secrets under `getUserIdentifier()`, often an e-mail address: an erasure by the privacy
  bundle left them in place, and the next holder of the address got them. It now takes the identifier of
  `DataSubjectUser::dataSubjectIdentifier()`, and `UserSecrets::store()` refuses an owner that holds an `@`:
  [installation](doc/installation.md#upgrading-from-03) tells how to move the secrets already stored.
- With Doctrine, a secret removed while its token was being refreshed was still handed to the task.
- A token obtained while its secret was being revoked, removed or erased is revoked at its service too: only the former
  one was, and the consent could stay open there.
- `SecretValue` no longer shows its value in `dump()` nor in the profiler.

### Added

- `RefreshInTransaction`, thrown by `accessToken()` when a refresh is due inside a transaction, before the service is
  called: a rollback brought back a refresh token the service had consumed.

- `phil:user-secrets:verify` opens every secret, whatever its key, without writing anything, and lists by owner, name and
  master key those that do not open. Until now only a rotation to a new key told them. From code,
  `SecretVerification::verify()` returns a `VerificationReport`.

### Changed

- `StoredSecretRepository` gains `inTransaction()`, which a store of your own implements.
- On MySQL and MariaDB, `BinaryKeysListener` maps `owner` and `name` in `utf8mb4_0900_bin`, which needs MySQL 8.0.17, and
  in `utf8mb4_nopad_bin` on MariaDB, no longer in `utf8mb4_bin`, as the family's other keys. Run
  `doctrine:migrations:diff`; no key changes, since neither column ever held a space.
- The development requirements accept `phil/privacy-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.

## 0.3.0-alpha - 2026-12-15

### Changed

- `ext-mbstring` is no longer required.

### Security

- Owners are compared byte for byte. On MySQL and MariaDB, whose default collations fold case and accents, the owner
  `alice` found, revealed, replaced, removed or erased the secrets of `Alice`: `BinaryKeysListener` maps `owner` and
  `name` in `utf8mb4_bin`, and a row the store hands out for another owner or name is treated as absent, whatever the
  store and its collation (audit P-4). Run `doctrine:migrations:diff`; [installation](doc/installation.md#upgrading-from-02)
  tells how to find a secret an owner stored over another's row.
- A failed revocation logs the exception's class and its integer code as `exception_code`, no longer its message
  redacted as `reason`: a connector's diagnostic may carry the token percent-encoded, escaped or cut, which no redaction
  foresees (audit P-69).
- A refresh no longer brings back a credential the owner replaced meanwhile. Each store gives the row a new `consent`,
  which refreshes keep; a token refreshed from a credential whose consent the row no longer holds is dropped, and the
  new credential is used, or refreshed in its turn (audit P-77). `StoredSecret::renew()` takes a refreshed value under
  the same consent.

## 0.2.2-alpha - 2026-12-08

### Changed

- The development requirements accept `phil/privacy-bundle` 0.4, the minor version of its main branch and no earlier
  one, so that the package installs on its own beside that bundle.

### Security

- The reason a failed revocation logs keeps a URL by its origin alone, `[redacted]` standing for its path as for its
  query and fragment: a revocation endpoint may carry an account or a token in its path.

## 0.2.1-alpha - 2026-11-29

### Security

- A revoker that fails is logged with a fixed message, the service, the exception's class and its message redacted,
  never with the exception itself: a connector's diagnostic that carried the token it was sending, a signed URL or an
  `Authorization` header no longer reaches the log. The redaction removes the secret's own tokens, the user
  information, query and fragment of URLs, the values of credential schemes and of fields named like a credential, and
  long opaque strings, and keeps one line of at most 240 characters. A sealed value that does not open is logged the
  same way. `ext-mbstring` is required.

## 0.2.0-alpha - 2026-11-24

Instants are written and read in UTC, whatever the time zone of the process.

### Changed

- The development requirements accept `phil/privacy-bundle` 0.3, the minor version of its main branch and no earlier
  one, so that the package installs on its own beside that bundle.
- `doctrine/dbal` is required, no longer for development only: the Doctrine store names the types of its parameters.
- Requires the latest minor of each dependency (`doctrine/orm` 3.8, `doctrine/dbal` 4.6, `symfony/polyfill-php86`
  1.43), and of each development requirement (`doctrine/doctrine-bundle` 3.4).

### Security

- The instants of `phil_user_secret` — expiry, creation, change, last use, revocation — are written and read in UTC,
  whatever the time zone of the PHP process, as `datetime_utc_immutable`, and the compare-and-swap passes its instants
  with the same type: a web server, a command and a worker in different time zones read the same instant, and an expiry
  can no longer move by a few hours. The SQL type does not change; a database written outside UTC is converted once
  ([Upgrading from 0.1](doc/installation.md#upgrading-from-01)).

## 0.1.0-alpha - 2026-11-20

### Added

- `Domain\ValueObject\Owner`, `SecretName`, `ServiceName`, `SecretValue` — a secret string that prints as
  `[redacted]`, is a sensitive parameter and refuses serialization — and `SealedSecret`, whose first byte names its
  `Domain\Encryption\SealedFormat`: `Algorithm` (3), written, its second byte the `SealedAlgorithm` —
  `KeyManagementAes256Gcm` (1) —, and `KeyManagement` (2), read; `InvalidSecret` for a value out of shape.
- `Domain\Credential\ApiKey` and `OAuthToken` — access token, refresh token, expiry, scopes; expiry within a leeway;
  a refreshed token keeping the previous refresh token — behind `Credential` and `CredentialKind`.
- `Domain\Model\StoredSecret`, the row of the table `phil_user_secret` keyed by owner and name, its format byte
  repeated in a column: sealed, re-sealed, re-keyed, revoked with its value wiped, its use dated; `RevokedSecret`.
  `Domain\Contract\StoredSecretRepository`, the port of the store, which finds the secrets of another key or of
  another format in one pass past the last one read, counts them by key, reads a row again past any cache, and saves a
  row by a compare-and-swap on its sealed value.
- `Application\Contract\EnvelopeCipher`, the port of envelope encryption under a named master key, which names its
  algorithm.
  `Infrastructure\KeyManagement\KeyManagementCipher`, its one implementation: the adapter to Symfony's experimental
  KeyManagement component (`symfony/key-management`, required), a data key per value wrapped by a KMS, the row as
  additional authenticated data, every failure of the KMS turned into `UnreadableSecret` or `SealingFailed` with the
  KMS's exception as the previous one. `Application\Encryption\Envelope`: the owner, name, service and kind sealed
  beside the credential and checked when it opens, a header of format and algorithm authenticated with the row, each
  value opened by its header, values of the earlier format still opened, `key_id` the master key as configured;
  `UnknownKey`, `UnreadableSecret`, `SealingFailed`.
- `Application\UserSecrets`: store, list without values, read by a `SecretAccess` of the owner with its purpose, typed
  reads of an API key and of an OAuth token refreshed through the application's `TokenRefresher` when it expires
  within the leeway, revoke, remove, erase an owner; `SecretNotFound`, `WrongCredentialKind`, `ExpiredToken`. A
  refresh runs under the `Application\Contract\RefreshLock` when there is one, rereads the row and refreshes only when
  no other process did, and saves the token by a compare-and-swap, a few attempts at most; `RefreshConflict`. An OAuth
  token revoked, removed or erased is revoked at its service by the application's `Application\Contract\TokenRevoker`
  (RFC 7009) once it is gone locally, a failure logged and audited, never thrown.
- `Infrastructure\Lock\SymfonyRefreshLock`, the refresh lock over Symfony's Lock component (`symfony/lock`,
  optional), one lock per secret held a bounded time.
- `Application\KeyRotation`: every secret of another master key, or of an earlier format, sealed again under the
  current one in the current format, batch by batch, each value written by a compare-and-swap so that a row stored,
  refreshed or revoked meanwhile is left as the other process made it; a value that does not open named by owner and
  name while the others rotate; what is left counted by key. `Application\RotationReport`.
- Audit hooks: `SecretEvent` and `SecretEventKind` — including the revocation at the service and its failure — handed
  by `AuditTrail` to every `SecretAuditor`;
  `Infrastructure\Audit\LoggerAuditor` writes them to a PSR-3 logger.
- Doctrine and in-memory stores.
- The configuration `phil_user_secrets`: current master key, the KMS — the component's default client or a client
  named by its service —, store, entity manager, refresh leeway, lock factory and how long a refresh holds its lock,
  logged events; token refreshers, token revokers and auditors autoconfigured; the Doctrine mapping prepended.
  `Infrastructure\DependencyInjection\KmsPass` stops the container, with a message that says what to change, when the
  KMS is not defined; `RefreshLockPass` gives `UserSecrets` FrameworkBundle's lock factory, or the one named, when it
  is defined.
- The commands `phil:user-secrets:generate-key`, which prints a master key for a local `sodium://` DSN, and
  `phil:user-secrets:rotate`, which fails when a value did not open and counts what is left with `--dry-run`.
- `Infrastructure\Privacy\UserSecretsPrivacy`: the module `user_secrets` of `phil/privacy-bundle`, which exports the
  list of a person's secrets without values and erases them with the account.
- The documentation in `doc/`, one file per topic, indexed by the README; the screens of the owner left to the
  application, with what they call.
- The Flex recipe in `recipe/0.1`: both bundles registered, the local KMS and the current key configured, and an
  empty `USER_SECRETS_KEY_2026` in `.env`.
