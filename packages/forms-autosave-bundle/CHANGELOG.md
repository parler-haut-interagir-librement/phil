# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/forms-autosave-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.6.0-alpha.

**To do when upgrading**: compile the assets again with the deployment. A store of your own implements two more methods,
and with `phil/privacy-bundle` the owner of a draft changes. See the [upgrade notes](UPGRADE.md).

### Added

- The drafts kept on the server are in the access answer and the erasure of `phil/privacy-bundle`, as the module
  `forms_autosave`. See [Access and erasure requests](doc/server-store.md#access-and-erasure-requests).
- `previous_secrets` keeps the secrets `secret` replaced: the drafts kept under them, in the browser and on the server,
  are still found, then kept under the new one. `secret` is `kernel.secret` by default. See
  [Changing the secret](doc/configuration.md#changing-the-secret).
- `PUT` takes an optional `save`, a name the browser gives a save, and `GET` answers it with the draft.
- New labels, in English and French: `failed`, `failedUnkept`, `refused`, `lastSaved`, `otherVersion`, `tooLargeServer`
  and `retry`.

### Changed

- Accepts `phil/api-contract-bundle` 0.4, the minor version its main branch opens, as well as 0.3.10.
- **Break.** `DraftStore` has two more methods, `ofOwner()` and `deleteOwner()`.
- A draft in the browser holds its expiry, `expiresAt`, written when it is saved: raising `ttl` no longer brings back an
  expired draft whose form was not opened since. A shorter `ttl` still applies at once.
- **Break.** With the server store, `phil/privacy-bundle` installed and no `server.owner`, a draft belongs to the current
  data subject rather than to the user identifier of Symfony Security: the two must agree for a request to find it.
- `phil/privacy-bundle` is accepted from 0.6.4 when it is installed.
- The field of `phil/block-editor-bundle` is no longer marked `data-phil-autosave="on"`: `data-phil-autosave-remount`
  alone keeps it, unless it is kept out.
- The documentation says to keep consent boxes out of drafts. See [The fields kept](doc/forms.md#the-fields-kept).

### Fixed

- A field in a group with `autosave: false` stays out of drafts, block editors included, even when the template renders
  the fields of the group one by one.
- An old tab no longer replaces a draft started again after the one it knew was discarded, sent or expired: the first
  revision of a draft is a random number instead of 1.
- A form sent while a draft was being saved deletes that draft too, although its answer had not come yet.
- A draft the server did not keep is told, with the time of the last one it kept and a button to try again; it is sent
  again when the network comes back.
- After a conflict, a draft of the server that cannot be read, is gone or comes from another version of the form is told
  or replaced. After a form changed, drafts were no longer saved on the server, silently.
- A save whose answer was lost is no longer told as the newer draft of another device.
- A draft too large for the server alone is told as kept on this device, once it is.
- A form grown too large no longer says that the draft saved before is still there once that draft has expired.
- The event `restored` names only the fields put back, no longer those now kept out of drafts.

## 0.5.1-alpha - 2026-12-29

### Fixed

- With the server store, what is typed while the server's draft is read is no longer replaced by it: the notice of a
  newer draft is shown, and the user chooses.
- A draft is told as discarded only once the browser and the server both deleted it. Otherwise the new label
  `discardFailed` says so, in English and French, and the notice stays to try again. A save on its way is waited for
  first, so that it does not bring the draft back, and the values put back are no longer saved as a new draft.
- A valid form answered by an error, `4xx` or `5xx`, keeps its draft, in the browser and on the server. See
  [Submissions](doc/forms.md#submissions).
- A form sent deletes only the revision of the server's draft that left with it: a draft saved since from another tab or
  device stays. The controller names that revision in the cookie `phil_forms_autosave_sent_<key>`, for a minute; assets
  compiled before this version do not, and the server's draft then stays until it is discarded or expires.
- `Draft saved.` is no longer said when the input changed while the draft was sent.
- After an invalid submission, the draft sent with the form is no longer told as a newer one from another device.

## 0.5.0-alpha - 2026-12-26

### Changed

- **Break.** The errors of the endpoints are RFC 9457 problems, `application/problem+json`, with a stable `type`
  (`urn:phil:problem:draft:conflict`…) and fixed words, instead of `{"error": …}` with the message of the exception.
  The statuses are the same, and a `409` still holds `revision`; the controller of the page reads nothing else.
- Requires `phil/api-contract` 0.2 and `phil/api-contract-bundle` 0.3. The class of the answers works without
  registering the bundle.
- Accepts `phil/safe-http` 0.6, the minor version its main branch opens, as well as 0.5.1.
- Requires `phil/api-contract-bundle` 0.3.10-alpha; earlier versions are no longer accepted.

### Fixed

- A form that grows too large to be kept no longer erases the draft saved in the browser before: it stays, and the
  status says so with the new label `tooLargeKept`, in English and French. See
  [The status](doc/javascript.md#the-status).

## 0.4.2-alpha - 2026-12-22

### Removed

- The suggestion of `phil/ux-kit-shadcn`, abandoned: the recipe `AutosaveStatus` comes from `phil/ux-kit-bundle` only.

### Security

- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.

## 0.4.1-alpha - 2026-12-18

### Changed

- The package is now called `phil/forms-autosave-bundle`, as its class `PhilFormsAutosaveBundle` and its type
  `symfony-bundle` say: its namespace is `Phil\FormsAutosaveBundle\`, its assets `@phil/forms-autosave-bundle` and its
  Stimulus controller `phil--forms-autosave-bundle--autosave`. `phil/forms-autosave` is no longer released; there is
  no alias.
- The suggestions name `phil/ux-kit-bundle`, the new name of `phil/ux-kit`.
- Requires `phil/safe-http` 0.5, the minor version published on 2026-12-15, and no earlier one.

### Security

- Refuses `symfony/routing` and `symfony/security-core` before 8.2.2 when installed: the package runs them when the
  application has them, and the security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` and
  `CVE-2026-149621`; `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` and `CVE-2026-149627`.
- Requires `symfony/form`, `symfony/http-foundation` and `symfony/http-kernel` 8.2.2: the security releases of Symfony
  of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted. The advisories fixed:
  `symfony/form` `CVE-2026-151734` and `CVE-2026-149616`; `symfony/http-foundation` `CVE-2026-149603` (high),
  `CVE-2026-149628` (high), `CVE-2026-151726` (high), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`,
  `CVE-2026-151222` and `CVE-2026-150267`; `symfony/http-kernel` `CVE-2026-149617` (high), `CVE-2026-149618`,
  `CVE-2026-149623`, `CVE-2026-149630`, `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and `CVE-2026-151743`.
- Requires `phil/safe-http` 0.5.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.4.0-alpha - 2026-12-11

### Changed

- A sealed draft names its algorithm: `KeyManagementSealer` writes a byte of format, `3`, and a byte of algorithm, `1`
  for the KeyManagement component's envelope encryption, ahead of the envelope, both authenticated with the content
  ahead of its context (DM-1, cryptographic agility). Drafts sealed before, the envelope alone, still open; drafts
  sealed now do not open with an earlier release, which deletes them when read.
- Accepts `phil/safe-http` 0.4, the minor version its main branch opens, as well as 0.3.

## 0.3.2-alpha - 2026-12-08

### Security

- `DraftController::save()` reads the body of a `PUT` with `RequestBody::read()` of phil/safe-http, to twice
  `server.max_bytes`: a longer body is answered `413` before a byte is read when its `Content-Length` says so, else once
  one byte past the ceiling is read. The whole body was read into memory first, however long, and only then compared
  with the bound. Requires `phil/safe-http` 0.3.0-alpha.

## 0.3.1-alpha - 2026-11-25

### Changed

- Requires the latest minor of each dependency (`symfony/service-contracts` 3.8, `symfony/translation-contracts` 3.8),
  and of each development requirement (`doctrine/orm` 3.8, `doctrine/dbal` 4.6, `doctrine/doctrine-bundle` 3.4,
  `twig/twig` 3.31, …).
- The development requirements take `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on
  2026-11-24.

### Security

- The names of the drafts and of their owners were the HMAC under the secret itself, `%kernel.secret%` by default,
  the same hash other bundles kept for the same user. `DraftKeys` derives its key by HKDF-SHA256 under
  `phil_forms_autosave.draft_key` (`DraftKeys::USAGE`). A draft saved before the update is no longer found: it is
  saved again at the next change.

## 0.3.0-alpha - 2026-11-20

The key of a draft kept on the server compares byte by byte on MySQL and MariaDB. See
[Upgrading from 0.2](doc/server-store.md#upgrading-from-02).

### Added

- `Infrastructure\Doctrine\BinaryKeysListener`, on the ORM's `loadClassMetadata` event and registered with the
  Doctrine store, and its `FIELDS`: the fields that compare byte by byte on MySQL and MariaDB.

### Changed

- On MySQL and MariaDB, `owner` and `draft_key` of `phil_form_draft` take the `utf8mb4` character set and the
  `utf8mb4_bin` collation in the schema the ORM generates, through `Infrastructure\Doctrine\BinaryKeysListener`.
  PostgreSQL and SQLite keep their default, which compares bytes already. The migration, which
  `doctrine:migrations:diff` writes:

  ```sql
  -- MySQL and MariaDB
  ALTER TABLE phil_form_draft
      MODIFY owner VARCHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
      MODIFY draft_key VARCHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL;
  -- PostgreSQL and SQLite: nothing to run.
  ```

  Apply it with `doctrine:migrations:migrate`, or run the statement by hand on MySQL and MariaDB; see the
  [upgrade guide](doc/server-store.md#upgrading-from-02).

### Fixed

- Under the default case-insensitive collation of MySQL and MariaDB, the draft `AbcdefghijklmnoP` was read, replaced
  and deleted for `abcdefghijklmnop`, and a first save of one failed with `409` while the other existed.

## 0.2.0-alpha - 2026-11-14

### Changed

- `DraftStore::remove(Draft $read)`: a draft is deleted only while the stored one is still the draft read, with the
  same revision and the same expiry; `DoctrineDraftStore` deletes by `DELETE … WHERE revision = ? AND expires_at = ?`,
  `InMemoryDraftStore` compares the same. A store of the application implements it.

### Fixed

- Two saves over the same expired draft no longer delete each other's: the second is a `RevisionConflict`, answered
  `409`, instead of removing the revision the first saved.
- A draft read while it no longer opens is no longer deleted when another revision was saved meanwhile.

## 0.1.0-alpha - 2026-11-12

### Added

- `DraftKey`: the opaque name of a draft, 16 to 64 URL-safe characters; `DraftContent`: the version of a form's
  structure and the values of its fields by name, bounded, read from and written to JSON; `InvalidDraft`, and
  `AutosaveException` for every exception of the bundle.
- `Draft`: a draft kept on the server under its owner's keyed hash and its key, versioned by a revision so that a save
  replaces only the revision read, its content sealed, kept until it expires, mapped for Doctrine as the table
  `phil_form_draft`.
- `DraftKeys`: the keys of drafts and the hashes of their owners, derived with a secret of the application.
- `Drafts`: read, save by revision, discard and purge the drafts of a user; an expired draft counts as none, one that
  no longer opens is deleted; `DraftCopy`, `RevisionConflict` and `DraftTooLarge`.
- The ports `DraftStore`, `DraftOwner` and `DraftSealer`; `DoctrineDraftStore`, by plain queries and compare-and-set;
  `InMemoryDraftStore`, for tests; `TokenDraftOwner`, the user of Symfony Security; `KeyManagementSealer`, by the
  envelope encryption of Symfony's KeyManagement component under `server.key`, through the client `server.kms` names
  (`symfony/key-management` suggested); `PlainSealer`, when encryption is turned off.
- `AutosaveTypeExtension`: the option `autosave` of every form — on a root form, the controller, the key derived from
  the form, its subject and its user, the structure version from `FormStructure`, the settings and the labels of
  `AutosaveLabels` on its tag, and with the server store the draft's URL and its CSRF cookie; on a field, `false` keeps
  it out and `true` puts it in; the field of `phil/block-editor-bundle` put in, its editor mounted again on restore.
- `SubmittedDraft` and `DoneCookie`: a submitted form kept in the request, and, if it is still valid when the response
  leaves, its draft deleted on the server and its key set in the cookie `phil_forms_autosave_done` for the browser.
- `DraftController`, `DraftRequest` and `Routes`: the endpoints of the server's drafts, `GET`, `PUT` and `DELETE` on
  one path per key, each behind the controller's header and Symfony's stateless CSRF token, never cached.
- `PurgeCommand`: `phil:forms-autosave:purge`, the expired drafts of the server deleted.
- `PhilFormsAutosaveBundle`, configured under `phil_forms_autosave`: `secret`, `ttl`, `debounce`, `max_bytes`, and
  `server` with `enabled`, `store`, `connection`, `encrypt`, `key`, `kms`, `max_bytes` and `owner`; the draft table
  mapped when the server store is on, the CSRF token listed among the stateless ones, the controller and its
  stylesheet given to AssetMapper; `ServerStorePass`, which completes the owner and the sealer and says what the server
  store lacks.
- The Stimulus controller `autosave`: drafts saved in local storage once the typing stops and when the form is sent or
  the page left, restored with a notice that can discard them, kept as submitted after an invalid submission,
  forgotten when the server says the form was sent; with the server store, saved by revision and a newer draft told
  with a notice that can use it or keep this one; a polite live region; its modules `fields`, `storage`, `debounce`,
  `csrf`, `server` and `ui`.
- `templates/status.html.twig`, the stylesheet `forms-autosave.css`, and the translations of the labels in English and
  French, domain `phil_forms_autosave`.
- A fuzz target on the reader of stored drafts.
