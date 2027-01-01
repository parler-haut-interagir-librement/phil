# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/identity-provider-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.10.0-alpha.

**When upgrading**: with the OpenID Connect provider and its Doctrine store, run the migration that the next
`doctrine:migrations:diff` writes, which widens two columns and keeps every row. See
[Upgrading from 0.9.1](doc/installation.md#upgrading-from-091).

### Security

- The recovery codes are keyed with the secret of the site. Their key was derived while the container was built, from
  the text `%kernel.secret%` or from the placeholder of an environment variable: the same known key on every site by
  default, under which a copy of the table could be searched for the codes, and one that could change at a deployment.
  **The codes made under such a key no longer work**: ask for new ones, see
  [Upgrading from 0.9.1](doc/installation.md#upgrading-from-091). Those of a site whose `secret` is written in clear in
  the configuration still do.
- The access of an application whose identifier has a dot can be withdrawn: the route refused it, and the page of the
  sessions failed where the router checks the requirements strictly.

### Added

- The event `identity.account.renamed`, `IdentityEventType::AccountRenamed`, when the name of an account becomes another
  one: an application that copies the name reads the new one from the account. It carries the account alone, and shows
  on the recent activity page; a `match` over the types needs that case.
- `previous_secrets`: the secrets `secret` replaced still open the links sent and the recovery codes made under them,
  and sign nothing, so that the secret may change without loss. See
  [Rotating the secret](doc/configuration.md#rotating-the-secret).

### Changed

- Accepts `phil/ddd-bundle` 0.7, the minor version its main branch opens, as well as 0.5 and 0.6.
- The development requirements accept `phil/audit-bundle` 0.5, the minor version its main branch opens, as well as
  0.4.

### Fixed

- A client may send a `nonce` of up to 2048 bytes, as the authorization request allows, and register a resource of up to
  2048 characters. Beyond 255 characters, the database refused the code or the token, or MySQL cut the value outside its
  strict mode: the ID token then no longer answered the client's request.

## 0.9.1-alpha - 2026-12-29

### Security

- Requires `phil/webauthn` 0.2: a passkey that says it is backed up without being eligible for backup is refused, at
  registration and at sign-in, and so is an answer with a `topOrigin`, the sign of a cross-origin frame.
- A sign-in is refused when the passkey's backup eligibility is no longer the one recorded at its registration.
  `RelyingParty::verifyAssertion()` takes it, last and optional.

### Fixed

- A person who has not given their second factor signs out by the logout a client of OpenID Connect asks for: the second
  step sent them to the challenge instead. `phil_identity_provider_oidc_end_session` joins the routes that stay open.

### Changed

- Accepts `phil/ddd-bundle` 0.6, the minor version its main branch opens, as well as 0.5.
- The development requirements take `phil/webauthn-fixtures` 0.2, the minor version released with it, and no earlier
  one.

## 0.9.0-alpha - 2026-12-26

### Added

- `phil:identity-provider:seal-signing-keys`, with the source `database`: encrypts under `secrets.kms_key` the signing
  keys an earlier version kept in clear. To run once after the upgrade.
- `GET /account/identities/link/{provider}`, the page that asks to confirm the link of a federated identity, where the
  person comes back after a recent proof; the page of the linked identities leads to it.
- The Flex recipe in `recipe/0.9`: the one of 0.3 without `secrets.allow_plaintext_secrets`, which stopped the test
  environment. A site installed with an earlier recipe removes the line itself: see
  [upgrading](doc/installation.md#upgrading-from-08).
- `SignInMethods`, which removes together the passkeys, second factors, linked identities, other addresses and consents
  of an account, and the event `identity.account.unproven_methods_removed`. `countOf()` counts them.
- `totp.lockout`, the wait after wrong codes of the second step, with `CodeAttempts`, the email `codes_locked` and the
  events `identity.second_factor.failed` and `identity.second_factor.locked`.
- `AccountUser::getSessionGeneration()`, over which the firewall signs its remember-me cookies: see
  [remember me](doc/sessions.md#remember-me).
- `Oidc\GrantRevocation`, which revokes what an account granted, to one client or to all.

### Changed

- **Break.** `ExternalProvider::start()` returns an `ExternalStart`, the answer and the `state` it carries, and the port
  gains `state()`, the one the callback brings back; `LinkIntents::remember()` and `take()` take it.
- **Break.** `secrets.allow_plaintext_secrets` and `PlainSecretCipher` are gone. `SecretCipher` is registered only with
  `secrets.kms_key`, and `SigningKeys` only with the source `database`. With the source `file` or `service`, the module
  `oidc` starts without `secrets.kms_key`.
- **Break.** The links that confirm a change of address sent before the upgrade stop working: the person asks for the
  change again.
- **Break.** A password reset that verifies the address for the first time removes the passkeys, the authenticator
  application, the recovery codes, the linked identities, the phone number, the other addresses and the consents added
  before; the page says so. An account whose address was already verified keeps them, and the page lists them.
- **Break.** `AccountMailer` gains `sendEmailChangeRequested()` and `sendCodesLocked()`; `GrantRepository` gains
  `exchangedFor()`, `isTokenRevoked()` and `grantedBy()`; `AccountSessionRepository::purge()` keeps the sessions closed
  since the date given. `OneTimeCodeAuthenticator` takes `CodeAttempts` third.
- **Break.** The account gains `failed_codes`, `codes_locked_until` and `session_generation`, and the token `parent_id`:
  a migration to run, see [upgrading](doc/installation.md#upgrading-from-08).
- **Break.** `Authorization::issueCode()` answers `access_denied` for an account with an authenticator application whose
  session proved no second factor.
- A name with a control character or a line break is refused with `name.invalid`.
- The development requirements accept `phil/rate-limit-bundle` 0.4, the minor version its main branch opens, as well as
  0.3.3.
- Accepts `phil/rate-limit` 0.2, the minor version its main branch opens, as well as 0.1.3.
- Accepts `phil/safe-http` 0.6, the minor version its main branch opens, as well as 0.5.1.
- The development requirements accept `phil/privacy-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.
- The development requirements name `phil/bench`, which runs the benchmarks.

### Fixed

- The purge removed a session as soon as it was closed, so that its device looked new, and risky, at the next sign-in.

- `audit: auto` and `activity.log: auto` find `phil/audit-bundle` whatever the order the two bundles are registered in:
  no event of the accounts reached its trail, and the page `/account/activity` stayed off. Both turn on with the upgrade
  where that bundle has a `serializer`: see
  [Upgrading from 0.8](doc/installation.md#upgrading-from-08).

### Security

- Requires `phil/passwords` 0.4.2-alpha, its latest security release; earlier versions are no longer accepted.
- The wrong codes of the second step are counted on the account: the count was the session's, so that whoever knew the
  password could guess without end by signing in again every four codes.
- A remember-me cookie or HTTP Basic opened the page asked for, and the OpenID Connect provider with it, without the
  second step of an account that has an authenticator application.
- A session closed from another device came back by its remember-me cookie. The cookie is cleared, and a copy of it
  refused when the firewall signs it over `sessionGeneration`.
- A withdrawn consent left its codes usable, a refresh under way kept its tokens, and the tokens exchanged by another
  client, or where the account is the one that acts, stayed active.
- A token exchanged from another is revoked with it, and none is given for a token revoked meanwhile.
- A sign-in link sent to the former address no longer signs in after a change of address.
- The emails greet by name only at the verified address of the account: a registration could send a text of its author's
  choice, a link included, to anyone's address.
- The current address is told as soon as a change of address is asked for, and again once it is done.
- A password reset also revokes the tokens tied to no session.

- Refuses `spomky-labs/pki-framework` before 1.6.5, which `web-token/jwt-library` installs: the earlier versions have
  advisories, the last one `GHSA-p4fv-3wh4-fgcj` of 2026-12-23, by which a chain of certificates costs seconds of CPU.
- A new password, changed, reset or removed, drops the change of address that waits and ends its link. Someone who had
  registered the address of another person, or stolen the password, could keep that link, follow it after the owner had
  reset the password, and take the account back.
- A password reset that proves the address for the first time removes the other ways to sign in that someone else could
  have added before: their passkey still opened the account, and the owner could not remove it.
- A federated identity is linked only by the answer of the start the person confirmed, told by its `state`: when they had
  left a link halfway at the provider, a page of another site could, for ten minutes, send them back with an identity of
  its own, which was linked to their account and could then sign in to it (audit P-2).
- The private signing keys of the database are always encrypted, as the TOTP secrets are: the module `oidc` refuses to
  start without `secrets.kms_key`, and a key in clear signs nothing, since whoever could write its row would choose it.
  See [upgrading](doc/installation.md#upgrading-from-08).
- Refuses `phil/audit-bundle` before 0.4.2-alpha, its latest security release, when installed; earlier versions are no
  longer accepted.

## 0.8.1-alpha - 2026-12-22

### Changed

- The development requirements take `phil/audit-bundle` 0.4, the minor version published on 2026-12-18, and no earlier
  one.
- The pages draw with the new `Button` and `Alert` of `phil/ux-kit-bundle`: a destructive button or a refusal takes
  `danger`, a submit button `primary`; the refusals and the notices, rendered with the page, take no live role.

### Fixed

- Codes, tokens, sessions and lockouts last the time set around a change of time, when the clock runs in a timezone that
  has one: it was an hour off.

### Security

- Requires `twig/twig` 3.32.1: the security release of Twig of 2026-12-21 fixes the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`, `CVE-2026-156285` and
  `CVE-2026-156286`.

## 0.8.0-alpha - 2026-12-18

### Added

- `password.strength_meter`, off by default: the forms that choose a password — registration, reset, account page —
  wrap the field in the `password-strength` recipe of the Symfony UX Toolkit, its meter turning from red at
  `password.min_score` and its labels translated (`password.strength.0` to `password.strength.4`). It is a hint, never a
  gate: the recipe has no `minScore`, and the server still judges. The application installs the recipe first.
- The token-exchange grant (RFC 8693), off by default (`oidc.token_exchange`): a confidential client exchanges an
  access token it holds — issued to it, or for one of its resources — for another, for the resource it names among its
  own (`resource`, or `audience`), with the scopes of the token or fewer and never `offline_access`. The new token lives
  no longer than the one exchanged, in its family and its session, so that whatever ends that one ends it. An actor
  token, the access token of the person who acts, names that person in `act`, checked as a delegation is. Discovery
  lists the grant once it is on.
- The `act` claim also in the userinfo answer and in the logout token of a session in which the person acted for
  another account; that logout token names the account acted for in `sub`, as the tokens did. `claims_supported`
  lists `act` once the application wires a `Delegations` service.
- `passkey/_invitation.html.twig`, an invitation to sign in with a passkey, the same for everyone, shown on the pages of
  a forgotten password and of a sign-in link with the module `passkeys`, and offered to the application's sign-in form.
- `phil:identity-provider:seal-totp-secrets`, with the module `totp`: encrypts under `secrets.kms_key` the TOTP secrets
  an earlier version kept in clear. To run once after the upgrade.

### Changed

- Requires `phil/ddd-bundle` 0.5 and `phil/ddd` 0.1, the shared vocabulary of the bundles with a Domain layer. The
  values a model or a setting refuses throw `Phil\Ddd\Exception\InvalidValue` instead of the bundle's own
  `Domain\Exception\InvalidValue`, removed with no alias: an application that catches it changes its `use`, and it no
  longer implements `IdentityProviderException`. `VerificationFailed` and `AuthorizationError` implement
  `Phil\Ddd\Exception\DomainError`: an application catches them with the other errors of the domain in a single
  `catch`; `MalformedInput`, bytes a reader could not read, is not an error of the domain and stays as it was.
- When a person acts for another account, the code is issued only once that account consented to the client itself,
  as the person who acts did on the consent page; otherwise the authorization answers `consent_required`. A
  first-party client asks neither.
- `LogoutNotifier::sessionEnded()` takes a fourth argument, `$acting`, the account each client's tokens were about and
  its actors; `SendLogoutToken` carries `$actors`, and `LogoutTokens::issue()` takes them.
- `Tokens::bearer()` returns the `act` claim of the token as a fourth element.
- `GrantRepository::forget()` also removes the codes and tokens that name the account among their actors.
- The development requirements take `phil/ux-kit-bundle`, the new name of `phil/ux-kit`, which the suggestions name too.
- `SecretCipher` gains `isEncrypted()`, and `SecondFactorRepository` gains `totpAccountIds()`. The property of
  `TotpCredential` is `$ciphertext`, read by `ciphertext()` in place of `storedSecret()`, and `sealAgain()` replaces it;
  the column stays `secret`.
- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.1.6 and 0.2.

### Security

- The TOTP secrets are always encrypted: the module `totp` refuses to start without `secrets.kms_key`, and
  `secrets.allow_plaintext_secrets` now covers the private signing keys only. A secret kept in clear by an earlier
  version opens no code, since whoever could write the row would choose the codes:
  `phil:identity-provider:seal-totp-secrets` encrypts them. Doctrine Doctor no longer reports `TotpCredential::$secret`.
- A registration from the form looks the address up, hashes the password, writes the new account and sends its link
  once the response is out (`Accounts::registerAfterResponse()`): a known address and a new one answer in the same
  time, without the extra write of a new account telling them apart. The address, the password and the name are still
  checked before the answer.
- The request of a sign-in link looks the address up, signs the link, sends it and journals it once the response is
  out, as a reset does.
- A disabled account is refused as a wrong password is, by any method: `DisabledAccountException` carries the message
  `Invalid credentials.`, and a password sign-in checks the stored hash first, so that neither the time nor the
  message tells that the address has an account. The key `account.disabled` is no longer shown, and the refusal does
  not count towards the lock.
- The erasure of an account deletes the codes and tokens issued while it acted for another account, which name it.
- Refuses `symfony/mailer` and `symfony/mime` before 8.2.2 when installed: the package runs them when the application
  has them, and the security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no
  longer accepted. The advisories fixed: `symfony/mailer` `CVE-2026-149610` and `CVE-2026-151733`; `symfony/mime`
  `CVE-2026-149604` (high), `CVE-2026-149605` (high), `CVE-2026-149606` (high), `CVE-2026-149607` and `CVE-2026-149608`.
- Requires `phil/passwords` 0.4.1-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/rate-limit` 0.1.3-alpha, its latest security release; earlier versions are no longer accepted.

### Fixed

- `passkey/_sign_in.html.twig` with `{conditional: false}` turns conditional mediation off: the `default` filter read
  `false` as empty and kept it on.
- `tests/Conformance/compose.yaml` defaults `PHIL_CONFORMANCE_WORK` to `var/conformance` at the root of the repository,
  as `run.sh` does, so that `docker compose` works without the script.

## 0.7.1-alpha - 2026-12-16

### Changed

- The development requirements take `phil/audit-bundle` 0.3, the minor version published on 2026-12-15, and no earlier
  one.

### Security

- Requires `symfony/http-foundation`, `symfony/http-kernel`, `symfony/routing`, `symfony/security-bundle`,
  `symfony/security-core` and `symfony/security-http` 8.2.2: the security releases of Symfony of 2026-12-16 fix the
  advisories on the earlier versions, which are no longer accepted. The advisories fixed: `symfony/http-foundation`
  `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high), `CVE-2026-149601`, `CVE-2026-149602`,
  `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`; `symfony/http-kernel` `CVE-2026-149617` (high),
  `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`, `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and
  `CVE-2026-151743`; `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` and `CVE-2026-149621`;
  `symfony/security-bundle` `CVE-2026-149632` (high), `CVE-2026-149612` and `CVE-2026-149650`; `symfony/security-core`
  `CVE-2026-149612`, `CVE-2026-151742` and `CVE-2026-149627`; `symfony/security-http` `CVE-2026-149632` (high),
  `CVE-2026-149629`, `CVE-2026-151728` and `CVE-2026-151739`.
- Requires `phil/safe-http` 0.5.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.7.0-alpha - 2026-12-15

### Security

- A reset link is also signed over the address it was sent to, and `Accounts::resetPassword()` checks that address
  under the lock of the account's row: a link still out at a former address no longer sets a password once the change
  of address is confirmed (audit P-1). The reset links sent before the update stop working; the person asks again.
- A federated identity is linked to a signed-in account only when the account asked for it: the form of
  `/account/identities` posts to `phil_identity_provider_external_link` (`POST /account/identities/link/{provider}`),
  after a recent proof (`PHIL_STEP_UP`) and with its CSRF token, which keeps the intent in the session for ten minutes
  (`LinkIntents`); the callback takes it once, for that account and that provider. A session alone that reached the
  callback used to add a way to sign in to the account. `ExternalIdentities::resolve()` takes `$linkAsked` and refuses
  with `external.link_unconfirmed` otherwise; `ExternalAuthenticator` and `ExternalController` take `LinkIntents`
  (audit P-2).
- The confirmation page of a sign-in link carries a CSRF token of the session, `phil_identity_provider_login_link`,
  that `LoginLinkIntentListener` checks before the `login_link` authenticator consumes the link: another site can no
  longer post a link of its own account from a visitor's browser and sign them in to it. A `_token` among the
  parameters of the link is dropped (audit P-24).
- The token endpoint checks the expiry, the redirect address and the PKCE verifier of a code before marking it used:
  whoever holds an intercepted code without its verifier neither spends it nor, by replaying it, revokes the tokens
  it gave (audit P-100).
- Requires `phil/safe-http` 0.5.0-alpha, released beside this version with its security fixes (credentials kept on the
  first origin across redirects, host lookup bounded by the timeout); earlier versions are no longer accepted. A host
  that resolves to no address now fails as unreachable rather than refused.

### Changed

- `tests/Conformance/run.sh` plays the OpenID Foundation's conformance suite at `release-v5.3.5` by default. The Basic
  OP, Config OP and RP-Initiated Logout OP plans pass as before, with the same three explained warnings;
  `doc/openid-conformance.md` names the gaps the plans leave out.
- Accepts `phil/url` 0.2, the minor version its main branch opens, as well as 0.1.6.

## 0.6.0-alpha - 2026-12-11

### Security

- Requires Symfony UX 3.9 (`symfony/ux-twig-component`), for its hardening of the requests the components answer;
  earlier versions are no longer accepted.
- A passkey response is read and checked by `phil/webauthn`, the verification this bundle now shares with
  `phil/webauthn-step-up`: client data whose `crossOrigin` is anything but `false` counts as a cross-origin frame, where
  only `true` did, and authenticator data longer than 4096 bytes is refused before it is read.
- Signing out closes the session's row, as `sessions.md` says: `SessionListener::onLogout()` ran after Symfony's
  `SessionLogoutListener` had emptied the PHP session that holds the row's identifier, so the session stayed open in
  the list of devices and sessions until its idle timeout or its maximum age. It now listens at priority 8.
- Registration and the forgotten password answer a known and an unknown address in the same time: the emails of the
  bundle are rendered and sent at `kernel.terminate`, once the response is out, by `AfterResponseAccountMailer`,
  which decorates `AccountMailer`; a reset is looked up, signed and sent then, and the events
  `identity.account.registered` and `identity.account.registration_for_known_email` are recorded then, with what an
  application sends from them. `TerminateAfterResponse` runs the work kept at `kernel.terminate`, at
  `console.terminate` and at the reset of the services, in the locale of the request, in the same process — nothing
  waits in a queue —; an error of a transport is thrown once the other messages left.
- A locked account has its stored hash checked, the answer thrown away, before its password is refused, and the refusal
  is the one of a wrong password: a `LockedAccountException`, a `BadCredentialsException` whose message key is `Invalid
  credentials.`, which does not count towards the lock. The translation keys `account.locked` and
  `error.account.locked` are removed.

### Added

- The `act` claim (RFC 8693, section 4.1): an account may act for another when the application aliases the new port
  `Application\Contract\Delegations` to a service, such as the one of `phil/delegated-accounts`. The code is then about
  the account acted for, and its access token, ID token and introspection name the actors in `act`, nested, each by its
  `sub` for the client. The chain is checked when the code is issued (`access_denied`), exchanged and refreshed
  (`invalid_grant`, a refresh revoking its family), introspected (`active: false`) and read by userinfo
  (`invalid_token`): an actor disabled or removed, an account named twice, a delegation the application no longer
  allows, or more actors than `oidc.actor_chain_limit` (1 by default, at most 5), and it is refused.
  `AuthorizationCode::actors()`, `IssuedToken::actors()`, `Application\Oidc\Actors`,
  `ProviderSettings::$actorChainLimit`, and the optional last arguments `delegations` of `Authorization` and `Tokens`.
  `identity.oidc.tokens_issued` records the nearest actor in `actor`. See [Upgrading from
  0.5](doc/installation.md#upgrading-from-05).
- `Application\Contract\AfterResponse`, and the optional arguments `afterResponse` of `Accounts` and `AccountLinks`.
- The recent activity page, `/account/activity` (route `phil_identity_provider_activity`): the sign-ins and failed
  attempts, devices and methods, and sensitive changes of the account over the last `activity.days` days, at most
  `activity.limit`, the latest first, each with its group, its date and the device of its session, linked from the
  account page, behind a recent proof (`step_up.attribute`). It reads what the bundle already writes to
  `phil/audit-bundle`, through `AuditBundleActivityLog`, or an `Application\Contract\ActivityLog` of the application
  named in `activity.log`; the module `activity` is on only when there is a log to read. `RecentActivity`,
  `ActivityEntry` (with `session()` and `device()`), `ActivityKind` and `IdentityEventType::activityKind()`, which says
  where each event goes.
- `identity.session.opened` records the coarse name of the session's device (`device`, such as "Firefox on Linux"),
  so that the recent activity page still names it once the session is closed.
- `Infrastructure\Audit\JsonPayloadReader`, the `PayloadReader` that `AuditBundleActivityLog` falls back on when the
  application gives none: a payload written as a JSON object of at most 4096 bytes, read as its scalar fields, its
  nested values left out.
- With phil/rate-limit-bundle, `Infrastructure\Abuse\AbuseReports` reports to its common channel of abuse a failed
  sign-in to a known account, an account locked, a refresh token reused, a sign-in refused by `login_throttling` and
  a registration refused by its limits, without the account; the channel names the client by its anonymized network.
  `AccountController` takes it as its last argument.

### Changed

- `Domain\WebAuthn\RelyingParty` verifies both ceremonies with `Phil\Webauthn\Verifier`, and `verifyAssertion()`
  returns a `Phil\Webauthn\VerifiedAssertion`. `Application\Passkeys::signIn()` returns the account and that
  assertion, instead of whether the user was verified.
- A sign-in with a passkey synced between devices records the RFC 8176 proof `swk` instead of `hwk`, the rule
  `phil/webauthn-step-up` follows: both count among the strong proofs, and an ID token's `amr` says which one it was.
  A client or an application that requires `hwk` in `amr` to recognise a passkey must accept `swk` too, or the
  passkeys synced by a platform (iCloud Keychain, Google Password Manager) no longer pass.
- The bundle requires `phil/webauthn`.
- Requires `phil/passwords` 0.4.0-alpha, released beside this version, whose dictionary of common passwords is the
  measured list of SecLists; earlier versions are no longer accepted.
- Reporting to the common channel of abuse needs `phil/rate-limit-bundle` 0.3, the first version with `AbuseReporter`.
- Accepts `phil/safe-http` 0.4, the minor version its main branch opens, as well as 0.3.

### Removed

- `Domain\WebAuthn\Cbor`, `AuthenticatorData`, `ClientData`, `CoseKey`, `PublicKey` and `VerifiedAssertion`, now
  `phil/webauthn`'s, and `Domain\Encoding\Der::rsaPublicKey()` and `p256PublicKey()`. The fuzz targets `cbor`,
  `authenticator-data` and `client-data` moved to `phil/webauthn`.

## 0.5.0-alpha - 2026-12-08

A change of address waits for its link, and an account's data goes to
phil/privacy-bundle. See [Upgrading from 0.4](doc/installation.md#upgrading-from-04).

### Added

- A test of each store reads a link token back in America/Toronto at the instant it was stored (audit T1, fixed by
  the `datetime_utc_immutable` columns); the tests of the links start their mock clock at the system time in UTC.
- `AccountErasure` gives out and erases what the bundle holds of an account. `export()` gives the account, its
  addresses, sessions, passkeys, second factors, linked identities, consents and active tokens, never a secret;
  `erase()` closes the sessions with the back-channel logout, revokes the families of the other tokens, deletes the
  codes, tokens, consents, passkeys, second factors, linked identities, addresses, stored links and sessions, then
  erases the account with `Account::erase()`: closed, its address replaced by `<identifier>@erased.invalid`, its name,
  password, phone, roles and waiting address removed, its row and identifier kept. It journals
  `identity.account.erased` once and finishes, run again, an erasure cut short.
- With `phil/privacy-bundle` installed (suggested, required in development), `IdentityPrivacy` hands that export and
  erasure to it as the module `identity_provider`, the data subject being the account's identifier; its report says
  `pseudonymised` for `phil_identity_account` and `deleted` for the other tables of the stores turned on.
- `AccountSessionRepository::forAccount()` and `forget()`, `GrantRepository::forget()`, `Account::isErased()` and
  `Account::ERASED_DOMAIN`.

### Changed

- A change of the sign-in address waits until the link sent to the new address is followed. `Accounts::changeEmail()`
  keeps the new address in `Account::pendingEmail()`, a new nullable column `pending_email`, journals
  `identity.account.email_change_requested` and returns whether a change waits; asking for the current address drops
  it. The account page sends the link of the new route `/confirm-email` (`AccountLinks::sendEmailChange()`,
  `SignedLinks::CHANGE`, signed over the address and the one that waits) and shows the address that waits; following it
  and confirming runs `Accounts::confirmEmailChange()`, which makes the change under a lock of the account's row,
  verified, journals `identity.account.email_changed`, and refuses with `409` an address another account took meanwhile.
  The former address then receives a notice (`AccountLinks::sendEmailChanged()`), and the page sends the new address to
  the passkey provider when the account signed in there is the one that changed. Until then, the account signs in and
  receives its reset links at the former address, and the passkey provider is sent that one.
- `AccountMailer` gains `sendEmailChange()` and `sendEmailChanged()`, with the templates `email/confirm_email` and
  `email/email_changed`; an implementation of its own adds them.
- Requires `phil/safe-http` 0.3.0-alpha and `phil/url` 0.1.6-alpha, released beside this version; earlier versions are
  no longer accepted.
- `PasswordCheckSemaphore` takes its slots through a semaphore of `symfony/semaphore`, which joins `require`: its
  `LockStore` holds each slot as a lock of the given `LockFactory`, from a starting slot drawn at random, in place of
  the round over the locks the bundle coded itself. The constructor, the configuration, the wait and the refusal with
  `password.busy` are unchanged. The locks are renamed `phil_identity_provider.password_check_0` and on, from
  `phil_identity_provider.password_check.0`: while two versions of the bundle run side by side on a server during a
  deployment, each caps its own processes.
- `RelyingParty::verifyRegistration()` given no moment checks the certificates of an attestation at the time of
  Symfony's `Clock::get()`, no longer at the system's: a test that freezes the clock freezes it too.
- Ed25519 keys sign with the `alg` `Ed25519` of RFC 9864, no longer `EdDSA`, which it deprecates: the header of the
  tokens, the key set and the discovery document say `Ed25519`; the signature bytes are unchanged.
  `SigningAlgorithm::EdDSA` is renamed `SigningAlgorithm::Ed25519`, stored as `Ed25519`. `EdDSA` is still read, as
  `Ed25519`: in `oidc.algorithm`, in the `alg` of a client's key, and in the header and key of a token to verify, so
  that the tokens issued before and the client assertions signed with it keep verifying
  (`SigningAlgorithm::fromJose()`). A stored signing key is published with the `alg` of its row. See [Upgrading from
  0.4](doc/installation.md#upgrading-from-04).
- `PrivateKey` builds its keys through an instance of `JWKFactory`, no longer its static methods, deprecated in
  `web-token/jwt-library` 4.3.0.
- Requires `phil/passwords` 0.3.0-alpha, released beside this version; earlier versions are no longer accepted.

### Security

- Requires `web-token/jwt-library` 4.3.1 or later, which fixes three advisories: ECDH-SS no longer reads an RSA private
  key of a key set as an elliptic curve scalar, PS256, PS384, PS512, RSA-OAEP and RSA1_5 no longer cost seconds without
  GMP, and the shared headers of a JSON JWE are no longer processed again for each recipient; earlier versions, 4.2
  included, are no longer accepted.
- The sign-in with a passkey, which anyone signed out may post, and its registration read the answer with
  `RequestBody::read()` of phil/safe-http: a `Content-Length` that declares more than `Passkeys::MAX_RESPONSE` is
  refused with `passkey.refused` before a byte is read, where the body was read to one byte past the limit first; an
  answer without a length, or longer than its length says, is still read to one byte past it and no further. Requires
  `phil/safe-http`.
- The threat model names a new open risk: a refresh token is rotated before the new tokens are issued, so an
  issuance that fails in between (a signing key out of reach, the database down) spends it and signs the person out,
  without granting anything. The order is kept on purpose, and a test plays that failure.
- A password sign-in with an unknown address hashes the password with the hasher of `AccountUser` before it is
  refused, so that it takes as long as a wrong password (`PasswordSignInListener::onUnknownAccount()`, at priority 258
  of `CheckPassportEvent`; the listener takes the password hasher factory). Symfony's own listener did nothing for the
  bundle's provider: named by `id`, it leaves the user class at `PasswordAuthenticatedUserInterface`, which no hasher
  is configured for. A registration with a known address hashes its password too, and throws the hash away, as a new
  account's is hashed.

## 0.4.4-alpha - 2026-12-02

### Added

- Passkeys in the autofill of the sign-in form, through conditional mediation: beside an identifier field whose
  `autocomplete` holds `webauthn`, as `autocomplete="username webauthn"`, the controller `passkey` of
  `passkey/_sign_in.html.twig` calls `navigator.credentials.get()` with `mediation: 'conditional'` when
  `PublicKeyCredential.isConditionalMediationAvailable()` exists and says yes. The button aborts the waiting request
  and starts it again when its own ceremony fails; `{conditional: false}` keeps the button alone.
- The Signal API of WebAuthn, through the new controller `passkey-signal` and `passkey/_signals.html.twig`:
  `/account/passkeys` sends `PublicKeyCredential.signalAllAcceptedCredentials()` with the passkeys that remain and
  `signalCurrentUserDetails()` with the account's names, and `/account` sends `signalCurrentUserDetails()` after a
  change of the name or the address when the account has a passkey. Each signal is sent only when the browser has
  its method. `Passkeys::signals()` gives the relying party, the user handle and the credential identifiers in
  base64url, and the names, as a `PasskeySignals`; `AccountController` takes `Passkeys` as its last argument.

## 0.4.3-alpha - 2026-12-01

### Security

- Requires `web-token/jwt-library` 4.2.6 or later, which fixes the advisories published on 2026-10-30 and 2026-11-08:
  the length of an AES-GCM tag, the key sizes of `dir`, AES key wrap and RSA, the timing of RSA-OAEP and RSA1_5, the
  cost of a crafted token, and decryption keys in stack traces; earlier versions are no longer accepted.
- Requires `phil/url` 0.1.2-alpha, which reads a path as a browser opens it, so that `..` and its encodings no longer
  get past an allowed prefix; earlier versions are no longer accepted.

## 0.4.2-alpha - 2026-11-29

A verification link used up while the address could not be written works again.

### Security

- `AccountLinks::consume()` takes the change the link leads to and runs it after the token is used up, in one call to
  `Application\Contract\Transactions::run()`: `/verify-email` uses up the stored token and verifies the address
  together, and a failed write gives the link back instead of leaving it used over an address still unverified.
  `AccountLinks` takes the transactions as its last argument; without them, the work runs as it comes.
- `PasskeyAuthenticator`, which anyone signed out may post to, and `PasskeyController::register()` read the whole
  body before `Passkeys` bounded the answer to `Passkeys::MAX_RESPONSE`. Both read the stream to one byte past that
  limit and no further, so that a longer answer is refused with `passkey.refused` without being held.

### Fixed

- `symfony/clock` is a requirement: `PasswordCheckSemaphore` waits on its `MonotonicClock`, which an installation
  without the development requirements did not have.

## 0.4.1-alpha - 2026-11-25

### Changed

- The first parameter of `Totp::__construct()` and `Totp::fromBase32()` is named `$seed`, the seed of the one-time
  passwords: a call that names it `secret:` names it `seed:`.

### Security

- Requires `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on 2026-11-24.
- A refresh token bound to its session applies `sessions.max_age` and `sessions.idle_timeout`: a refresh touches the
  session, closes it past either bound — its tokens revoked, its clients told, `identity.session.closed` written with
  the reason — and is refused with `invalid_grant`, so a session never touched again cannot keep issuing tokens through
  refresh. Within the bounds, a refresh counts as the activity of the session; no refresh token of a session expires
  after `sessions.max_age`. `Tokens` takes `Sessions`, last and optional, and `Sessions::endsAt()` gives the end of a
  session at its maximum age.

## 0.4.0-alpha - 2026-11-24

The accounts take identifiers of up to 36 characters, a canonical address, a state in
place of `disabled_at` and a table of addresses, to migrate with two updates; a table of revoked families to migrate;
the instants are written in UTC, a database written in another time zone to convert once; a client assertion names
the issuer alone in its `aud`, and a client without PKCE sends a `nonce`; sessions close after two hours without a
request and twelve hours after they opened, unless `sessions.idle_timeout` and `sessions.max_age` say otherwise; a
sign-in link is consumed by the button of the page it opens.
See [Upgrading from 0.2](doc/installation.md#upgrading-from-02).

### Added

- `accounts.id_generator` and the port `Application\Contract\AccountIdGenerator`, which gives a new account its
  identifier: `ulid`, the default (`Application\Identifier\UlidAccountIdGenerator`), `uuid_v7`
  (`UuidV7AccountIdGenerator`, by the Uid component), or a service of the application. `Account::ID_PATTERN` and
  `ID_MAX_LENGTH`: 1 to 36 letters, digits and hyphens. `Accounts` takes the generator, last and optional.
- The canonical form of the sign-in address, `Account::emailCanonical()`, column `email_canonical`, unique:
  registration with another spelling of a known mailbox answers as for the known address, and a change to it is
  refused with `email.taken`. The port `Application\Contract\AddressCanonicalizer`, `Application\EmailCanonicalizer`,
  `accounts.strip_subaddress` and `accounts.canonicalizer`; `AccountRepository::findByCanonicalEmail()`. `Accounts`
  takes the canonicalizer, last and optional.
- Addresses by purpose: `Domain\Account\AddressPurpose` (`sign_in`, `recovery`, `notices`),
  `Domain\Model\Account\AccountAddress` in the table `phil_identity_address`, with a canonical form unique for each
  purpose, `Domain\Contract\AccountAddressRepository` with its Doctrine and memory stores, and
  `Application\AccountAddresses` (`set()`, `verify()`, `addressFor()`, `of()`, `get()`, `remove()`); the events
  `identity.address.set`, `identity.address.verified` and `identity.address.removed`, and the key
  `error.address.sign_in`, in English and in French.
- Generic account states: `Domain\Account\AccountState` (`active`, `pending`, `suspended`, `closed`),
  `Account::state()`, `stateChangedAt()` and `changeState()`, and `Accounts::changeState()`, which journals
  `identity.account.state_changed` and closes the sessions of an account that leaves `active`.
- `links.mode: stored`: the links that verify an address and reset a password carry a random token whose keyed hash
  `phil_identity_link_token` keeps (`Domain\Model\Link\LinkToken`, `Domain\Contract\LinkTokenRepository` with its
  Doctrine and memory stores), consumed once and revocable. `SignedLinks` takes the store, last and optional, and gains
  `isStored()`, `consume()` and `revoke()`; `AccountLinks::consume()` and `revoke()`, which journals
  `identity.links.revoked`. `phil:identity-provider:purge` removes the expired tokens.
- `lockout.enabled` — `lockout: false` — and `LockoutPolicy::$enabled`: failed sign-ins are counted and lock nothing,
  guessing being left to `login_limiter`.
- The attestation of passkeys: `passkeys.attestation` (`conveyance`, `trusted_roots`, `require_trusted`,
  `allowed_aaguids`, `denied_aaguids`, `backup`), `Domain\WebAuthn\AttestationPolicy`, `AttestationStatement`, which
  reads the formats `none` and `packed` — self attestation, and certificates chained to the trusted roots —, and
  `AttestationType` (`none`, `self`, `unverified`, `trusted`). `Passkey::attestationFormat()` and `attestationType()`,
  columns `attestation_format` and `attestation_type`; `RegisteredCredential` carries them. A passkey that breaks the
  policy is refused with `passkey.not_accepted`, in English and in French; `identity.passkey.added` carries `aaguid`,
  `backup_eligible` and `attestation`. `RelyingParty` takes the policy, and `verifyRegistration()` the time the
  certificates are checked at, both last and optional.
- The source of the signing keys: `oidc.signing_keys` (`source`, `automatic_rotation`, `files`, `sealed`, `service`),
  the ports `Application\Contract\SigningKeySource` and `Application\Contract\Signer`, `SigningKeys` as the source
  `database`, `Application\Oidc\FileSigningKeys` for key files, and `phil:identity-provider:seal-key`, which seals a
  key file under `secrets.kms_key`. `phil:identity-provider:rotate-keys` gains `--force`, and changes nothing without it
  when `automatic_rotation` is false.
- `PrivateKey::sign()` and `thumbprint()`, and `Application\Jose\LoadedKeys`, where `SigningKeys` keeps the key it
  decrypted and loaded. `Der::ecdsaSignature()` and `Der::certificate()`.
- The documentation of identifiers, states, addresses by purpose, stored links, turning the lock off, attestation and
  the sources of the signing keys.
- `password.semaphore` (`enabled`, `slots`, `wait`, `lock_factory`), on by default with 4 slots and a wait of 3
  seconds: `Infrastructure\Security\PasswordCheckSemaphore`, `SemaphorePasswordHasher` and
  `SemaphorePasswordHasherFactory`, a decorator of `security.password_hasher_factory`, cap the password hashes and
  checks of the accounts computed at once on each server, by locks of the Lock component on flock files by default;
  past the wait the sign-in is refused with `password.busy`, which never counts towards the lock of the account.

### Changed

- The account identifier of every table holds up to 36 characters instead of a fixed 26; `Account::register()` accepts
  1 to 36 letters, digits and hyphens. `AccountUserProvider` tells an identifier from an address by the `@` of the
  address. Migration: run `bin/console doctrine:migrations:diff` and apply it.
- `disabled_at` of `phil_identity_account` gives way to `state` and `state_changed_at`: `Account::isDisabled()` is true
  in any state but `active`, `disabledAt()` reads when the account stopped signing in, and `enable()` takes the moment
  of the change. Migration: `UPDATE phil_identity_account SET state = 'suspended', state_changed_at = disabled_at WHERE
  disabled_at IS NOT NULL`, and `UPDATE phil_identity_account SET email_canonical = email`, before the columns become
  required.
- `Account::register()` and `changeEmail()` take the canonical form, last and optional; `AccountRepository` gains
  `findByCanonicalEmail()`.
- With a conveyance other than `none`, the attestation statement of a new passkey is read: a `packed` statement whose
  signature does not verify refuses the registration.
- `Tokens`, `LogoutTokens` and `MetadataController` take a `SigningKeySource`, and `Jws::encode()` a `Signer`;
  `SigningKeys` and `PrivateKey` are ones. `Jws::encode()` writes the token itself and signs with the key `PrivateKey`
  loaded once — an OpenSSL key for RS256 and ES256, the libsodium secret key for EdDSA — instead of rebuilding it at
  each signature: an RS256 signature takes about 2.2 ms instead of 3.6, ES256 about 33 µs instead of 90.
- An Ed25519 private key whose public half is not the one of its seed is refused.
- The tests of `phil:identity-provider:seal-key` read its message without the line breaks of the console, which wraps
  its blocks at 80 columns: a long temporary path no longer splits `cannot be read` over two lines.
- `MailerAccountMailer` takes the transports of the Mailer component (`Symfony\Component\Mailer\Transport\TransportInterface`)
  and a `Symfony\Component\Mime\BodyRendererInterface` in place of `MailerInterface`; each account email has a text
  part, `@PhilIdentityProvider/email/<message>.txt.twig`, that writes the link in full, and a `TrackingHeader` that
  turns off the provider's tracking of opens and clicks. The default `SmsSender` is a `NotifierSmsSender` on a texter
  of the SMS transports, without a bus, in place of the service `texter`.
- `GrantRepository` gains `revokeFamily()` and `isFamilyRevoked()`; an implementation of its own adds them. The new
  table `phil_identity_revoked_family` (`Domain\Model\Oidc\RevokedFamily`) keeps the marks of the families revoked,
  removed by `phil:identity-provider:purge` once expired. Migration: run `bin/console doctrine:migrations:diff` and
  apply it.
- Every instant column of the bundle's tables is mapped as `datetime_utc_immutable`, and every instant a query passes
  is typed so: the SQL type is the same, and `doctrine:migrations:diff` writes no change.
- The `aud` of a client assertion is the issuer alone, as a string (draft-ietf-oauth-rfc7523bis):
  `ProviderSettings::assertionAudiences()` gives the issuer, and an assertion for the token endpoint or with its
  audiences in an array is `invalid_client`. `oidc.client_authentication.legacy_assertion_audiences`, off by default,
  and `ProviderSettings::$legacyAssertionAudiences`, last and optional, accept both again.
- `AuthorizationRequestParser` refuses, with `invalid_request` sent back to the client, a request that carries neither
  a PKCE challenge nor a `nonce` (RFC 9700, section 2.1.1): a client registered with `--pkce-optional` sends a `nonce`.
  `oidc.require_nonce_without_pkce`, on by default, `ProviderSettings::$nonceWithoutPkce` and the second argument of
  `AuthorizationRequestParser`, both optional, lift the rule for a test suite; the conformance application does.
- Requires the latest minor of each dependency (`doctrine/orm` 3.8, `doctrine/dbal` 4.6, `twig/twig` 3.31,
  `phil/passwords` 0.2, …), and of each development requirement (`doctrine/doctrine-bundle` 3.4,
  `symfony/ux-twig-component` 3.8, `symfony/dom-crawler` 8.2, `symfony/http-client-contracts` 3.8, …). The lockout
  delay is computed in integers.

### Fixed

- The verification, reset and sign-in links went through `MailerInterface`, and the codes sent by text message through
  the texter `texter`: where Messenger routes `SendEmailMessage` and `SmsMessage` to an asynchronous transport, as its
  recipe does, the link or the code waited in the queue, in the failure transport and in their backups, where reading
  it was enough to take the account. They are handed to the transports in the request, and nothing of them is queued.
- When two requests presented one code or one refresh token, the one that lost could revoke the family after the
  winner used the grant and before it saved its new tokens, which then stayed valid. The family is marked revoked
  before its tokens are, and the winner reads the mark once its tokens are saved: they are revoked with the family and
  the winner is refused.
- The instants were written in the time zone of the process and read in the time zone of the reader: where the web
  server and the workers or the console ran in different zones, an expiry read back was shifted, and a token past its
  expiry could be accepted. They are written and read in UTC whatever the time zone of the process.

### Security

- A session of the provider lived as long as PHP kept it: a stolen session cookie stayed good. A session closes after
  `sessions.idle_timeout` seconds without a request, 7200 by default, and `sessions.max_age` seconds after it opened,
  43200 by default; `Sessions::touch()` and `Sessions::openFor()` close it as from another device, its tokens revoked,
  and `identity.session.closed` carries the reason. `Sessions` takes both bounds, last and optional; 0 in the
  configuration leaves a bound out.
- A sign-in link was consumed by the GET that followed it: a mail scanner or a link preview burned its single use and
  received the session. The bundle sets `check_post_only` on the `login_link` authenticator of its check route
  (`LoginLinkPostOnlyPass`), and the route shows on GET a page whose button posts the link, without script, with no
  referrer and out of caches (`LoginLinkController::confirm()`, `login_link/confirm.html.twig`, the keys
  `login_link.confirm` and `action.sign_in_link`, in English and in French).
- A burst of failed sign-ins spread over many accounts and addresses passed under the limiters and hashed every
  password at once, each Argon2id hash taking tens of mebibytes, until the server ran out of memory: the hashes wait
  for a slot of `password.semaphore`.
- The limiters of the sign-ins and of the registrations keyed their counts by the HMAC of the address and of the
  identifier under `secret` itself, the same hash other bundles kept for the same address. `LoginRateLimiter` and
  `RegistrationRateLimiter` derive their keys by HKDF-SHA256 under `phil_identity_provider.login_limiter` and
  `phil_identity_provider.registration_limiter` (`USAGE` of each). The counts start again at the update.

## 0.3.0-alpha - 2026-11-20

The links of the emails point to `public_origin`, and the `prod` environment refuses
to boot without it or `framework.trusted_hosts`; registration is limited by default; the keys of the tables take the
binary collation on MySQL and MariaDB, to migrate; the provider gains client assertions, the `client_credentials` grant
and resources, new columns and a table to migrate, and refresh tokens bound to their session by default. See
[Upgrading from 0.2](doc/installation.md#upgrading-from-02).

### Added

- `public_origin`: the canonical address of the site, such as `https://example.com`, that the links sent by email
  point to. `Application\Contract\LinkOrigin`, the port that puts each link on it, and
  `Infrastructure\Routing\RouterLinkOrigin`, which generates the link while the router's context names that origin and
  gives the request's context back at once; the origin and the links are read by `phil/url`.
- `registration.rate_limit`, on by default: `per_ip` (`limit` 10, `interval` 1 hour), `per_address` (`limit` 5,
  `interval` 1 hour) and `resend_delay` (5 minutes), with `Infrastructure\Security\RegistrationRateLimiter` and the
  service `phil_identity_provider.registration_limiter`. A refused registration answers `429` with the form and
  `error.registration.too_many`, in English and in French.
- `Infrastructure\Doctrine\BinaryKeysListener`, on the ORM's `loadClassMetadata` event, and its `FIELDS`: the keys
  that compare byte by byte on MySQL and MariaDB.
- `OneTimeCodeAuthenticator::MAX_FAILURES` and `FAILURES`: the wrong codes in a row a session may post.
- Client authentication by `private_key_jwt` (RFC 7523): a confidential client registers the public keys it signs client
  assertions with — `Client::register()` and `ClientRegistry::register()` take `$jwks`, `--jwks` on
  `phil:identity-provider:client:create` — and receives no secret. `Application\Oidc\ClientAssertions` checks the
  signature with the key the `kid` names, `iss` and `sub`, `aud` — the issuer, or the token endpoint at the issuer's
  origin —, `exp`, `iat` and `nbf` within `oidc.client_authentication.clock_skew`, an expiry at most
  `oidc.client_authentication.assertion_max_lifetime` ahead, and a `jti` used once, recorded in the new table
  `phil_identity_assertion` (`Domain\Model\Oidc\UsedAssertion`, `GrantRepository::useAssertion()`).
  `ClientRegistry::replaceJwks()`, `Client::replaceJwks()` and `phil:identity-provider:client:keys` replace the keys;
  the event `identity.oidc.client_keys_replaced` (`IdentityEventType::ClientKeysReplaced`).
- `oidc.client_authentication.methods`, the methods the provider accepts — all four by default —, and
  `Domain\Oidc\ClientAuthMethod`; `Client::accepts()` names the one method of each client. `Tokens::authenticateClient()`
  takes the method and the path of the token endpoint, last and optional; `ClientCredentials` reads
  `client_assertion_type` and `client_assertion`, and gives the method.
- The `client_credentials` grant (`Tokens::clientCredentials()`): a confidential client that registered resources asks
  an access token for itself, for one of its resources, whose `sub` is the client, without an ID token nor a refresh
  token; userinfo refuses it. `oidc.extra_scopes` declares the scopes of resources.
- Resources (RFC 8707): `Client::resources()`, `allowsResource()`, `--resource` on
  `phil:identity-provider:client:create`; the `resource` of a token request, compared in its canonical form, is the
  `aud` of the access token and of introspection (`IssuedToken::audience()`, column `audience`). The errors
  `invalid_target` and `unauthorized_client` (`OAuthError::invalidTarget()`, `unauthorizedClient()`).
- `oidc.refresh_token_bound_to_session`, on by default, and `oidc.session_max_age`: a refresh token issued in a session
  is refused once the session is closed or older than the bound, its family revoked, and never expires past the bound.
  `Tokens` takes the `AccountSessionRepository`, last and optional.
- `oidc.id_token.acr`, `oidc.id_token.idp` and `oidc.id_token.session_start`: the optional claims `acr`, `idp` and
  `session_start` of the ID token, listed by the discovery document with `acr_values_supported`.
- `Application\Contract\ClaimsProvider`, the port of the claims an application adds to userinfo, autoconfigured with the
  tag `phil_identity_provider.claims_provider`, and `Application\Oidc\UserClaims`, which adds them after the claims of
  the scopes and refuses a provider that answers a claim already set. `Tokens::bearer()` gives the client of the token
  as its third member; `UserinfoController` takes the `UserClaims`, last and optional.
- Back-channel logout (OpenID Connect Back-Channel Logout 1.0), with `oidc.backchannel_logout` (`enabled`, `bus`,
  `http_client`, `timeout`): a client registers its address (`--backchannel-logout-uri`, `Client::backchannelLogoutUri()`,
  column `backchannel_logout_uri`); when a session closes, `Sessions` tells the clients it issued tokens to through the
  port `Application\Contract\LogoutNotifier`, whose adapter `Infrastructure\Messenger\MessengerLogoutNotifier`
  dispatches one `SendLogoutToken` of identifiers per client; `SendLogoutTokenHandler` posts the logout token that
  `Application\Oidc\LogoutTokens` signs, and throws `DeliveryFailed` on a failed answer so that Messenger tries again.
  `Sessions` takes the `LogoutNotifier`, last and optional; the discovery document announces
  `backchannel_logout_supported` and `backchannel_logout_session_supported`. `symfony/messenger` and
  `symfony/http-client` are suggested.
- The subject strategy, `oidc.subject` (`type`, `salt`) and `Domain\Oidc\SubjectType`: the account's internal
  identifier (`account`, the default), an opaque identifier the same for every client (`public`), or a pairwise one per
  sector (`pairwise`), derived by `Application\Oidc\Subjects` as an HMAC-SHA256 under the salt. A client's sector is
  the host it registers (`--sector-identifier`, `Client::sector()`, column `sector_identifier`) or the host its redirect
  addresses share. The ID token, the access token, introspection, userinfo, the logout token and the check of an
  `id_token_hint` use it; `Tokens::subject()` gives it, and the discovery document names the type. `Claims::of()` and
  `UserClaims::of()` take the subject, last and optional.
- `Jws::unverifiedClaims()`: the claims of a token read under the same bounds, its signature not verified, to learn the
  client a client assertion names.
- The documentation of client authentication, token families, refresh tokens bound to the session, resources and the
  `client_credentials` grant, and the threats of token families.
- The Flex recipe in `recipe/0.3`: the configuration of `recipe/0.1` with `public_origin` read from `APP_PUBLIC_ORIGIN`,
  null while it is unset.

### Changed

- In the `prod` environment, the bundle refuses to boot when neither `public_origin` nor `framework.trusted_hosts` is
  set. The origin is read when the kernel boots, in every environment: one with a path, a query, a fragment or an IP
  address is refused, and `localhost` is accepted only in debug mode.
- `registration` is a section that can be turned off: `registration: true` and `registration: false` keep their
  meaning, and `registration: { rate_limit: false }` turns the limits off.
- `symfony/rate-limiter` joins `require`.
- `IssuedToken::accountId()` returns null for a token of the `client_credentials` grant; the column `account_id` of
  `phil_identity_token` is nullable. `Client` gains the nullable columns `jwks` and `resources`; `Client::isPublic()` is
  false for a client with keys, and `Client::rotateSecret()` refuses a client without a secret. Migration: run
  `bin/console doctrine:migrations:diff` and apply it.
- `TokenController::AUTH_METHODS` is removed: the discovery document lists the methods of
  `oidc.client_authentication.methods`, `private_key_jwt` among them, with
  `token_endpoint_auth_signing_alg_values_supported`, and the grant `client_credentials`. Introspection answers `aud`.
- `phil:identity-provider:client:list` shows the clients with keys and their resources.
- A refresh token of a session that ended is refused: set `oidc.refresh_token_bound_to_session: false` to keep the
  refresh tokens of a closed session alive.
- `AccountLinks` and `LoginLinkController` take a `LinkOrigin`, last and optional; the sign-in link is generated
  without the request. `AccountController` takes a `RegistrationRateLimiter`, last and optional.
- On MySQL and MariaDB, the identifiers of every table, `email` of `phil_identity_account`, `client_id`, `account_id`,
  `session_id` and `family` where they are, and `provider` and `subject` of `phil_identity_linked` take the `utf8mb4`
  character set and the `utf8mb4_bin` collation in the schema the ORM generates. Migration: run
  `bin/console doctrine:migrations:diff` and apply the `ALTER TABLE … MODIFY` it writes. PostgreSQL and SQLite keep
  their default, which compares bytes already.
- The tests generate the keys of P-256 with a short coordinate when they run: the repository keeps no private key.

### Fixed

- A refresh that narrows the scope keeps `openid`: its answer still carries an ID token, and its access token still
  reads userinfo.
- The token endpoint refuses an optional parameter — `code_verifier`, `scope` — longer than 4096 bytes with
  `invalid_request`, as it does a required one.

### Security

- The links of the reset, verification and sign-in emails were built on the `Host` header of the request: a request
  naming another host sent the person a genuine signed link to that host, and one click handed its token over. They
  are built on `public_origin`, or on a host `framework.trusted_hosts` accepted.
- Registration had no limit: each request cost a password hash, a row and an email.
- The code of the second step could be guessed without limit within one session: five wrong codes in a row sign the
  session out.
- A session that holds no proof, such as one restored by `remember_me`, answered `max_age` as if its person had just
  signed in: it signs in again.
- Under the default case-insensitive collation of MySQL and MariaDB, the client `App` was found for `app`, the
  federated subject `AbC` for `abc`, and an address with an accent for the one without.

## 0.2.0-alpha - 2026-11-17

Introspection, userinfo and the authorization endpoint refuse what they accepted,
the modules that keep secrets need a key or an explicit option, the address is verified by a form, and three
repository contracts gain a method.

### Added

- `login_limiter` and the service `phil_identity_provider.login_limiter`, `Infrastructure\Security\LoginRateLimiter`:
  the limiter the firewall's `login_throttling` names with its option `limiter`. It counts per address — an IPv6
  client by its /64 network —, per identifier and address, and per identifier whatever the address, against guessing
  spread over many addresses; its keys are keyed hashes. Needs `symfony/rate-limiter`, suggested. Its cache pool is
  handed to the `RateLimitGuard` of `phil/rate-limit`, which joins `require`: in the `prod` environment, a pool local
  to each server fails the container build unless `login_limiter.single_server` is true.
- `secrets.allow_plaintext_secrets`, false by default: whether TOTP secrets and private signing keys may be kept in
  clear when `secrets.kms_key` is null.
- `Application\Contract\Transactions`, with `Infrastructure\Doctrine\DoctrineTransactions` and
  `Infrastructure\Memory\ImmediateTransactions`: work that writes to several stores at once.
- `Accounts::resetPassword()`: the password a reset link asks for, set once.
- The template `account/verify` and the texts `title.verify` and `verify.confirm`, in English and in French.

### Changed

- With the module `totp` or `oidc`, a null `secrets.kms_key` is refused unless `secrets.allow_plaintext_secrets` is
  true; a key without `symfony/key-management` is refused instead of falling back to `PlainSecretCipher`. Setting a
  key encrypts what is written from then on: the threat model says how to replace what was written in clear before.
- `GET /verify-email` shows a page that asks to confirm; `POST /verify-email`, with the link and a CSRF token,
  verifies the address.
- `Accounts::changePassword()` takes `$keepSession` and closes every other session of the account; `Accounts` takes
  `Sessions`, last and optional.
- `AccountUser::isEqualTo()` compares the password hash: a session signed in before the password changed or was
  removed is signed out at its next request.
- `AccountRepository::apply()`: a repository of the application's own implements it, reading the row again and holding
  it while the change applies. `Account::$createdAt` is no longer a read-only property, for the same reason as those
  of `TotpCredential`. The schema does not change.
- `Sessions` takes `Transactions`, last and optional, and revokes the tokens of a session before it closes the row.
- `SecondFactorListener::OPEN_ROUTES`: the routes open before the second step, by their exact names.
- `AuthorizationRequestParser::PROMPTS` is public and no longer holds `select_account`; the discovery document reads
  `prompt_values_supported` from it.

- `GrantRepository::consumeCode()` and `GrantRepository::rotateToken()`: a repository of the application's own
  implements them, each by one conditional write that tells whether this call changed the row.
- `SecondFactorRepository::apply()`: a repository of the application's own implements it, reading the row again and
  holding it while the change applies.
- `TotpCredential::$secret` and `TotpCredential::$createdAt` are no longer read-only properties, so that the store can
  read the row again over the object. The schema does not change.
- `doctrine/dbal` moves from `require-dev` to `require`: the Doctrine stores name its types and lock modes.
- `SigningKeys` takes a `LockFactory`, after the clock; `symfony/lock` joins `require`, and `oidc.lock_factory` names the
  service, `lock.factory` by default.

### Security

- `Tokens::introspect()` answers `active: false` for the tokens of a disabled account, as `Tokens::bearer()` refuses
  them; an access or refresh token of a disabled account was reported active until it expired or was revoked.
- `Tokens::exchangeCode()` marks the code used with `GrantRepository::consumeCode()`: two requests presenting the same
  code at the same time could both receive tokens; the second is now refused as a reuse and revokes the family.
- `Tokens::refresh()` rotates the refresh token with `GrantRepository::rotateToken()`: two requests presenting the same
  refresh token at the same time could both rotate it; the second is now refused as a reuse and revokes the family.
- `SecondFactors` accepts a TOTP counter and crosses out a recovery code through `SecondFactorRepository::apply()`,
  under `SELECT … FOR UPDATE` with Doctrine: the same code presented by two requests at the same time could be accepted
  twice; it is now accepted once.
- `SigningKeys` makes the first key and each rotation under the lock `phil_identity_provider.signing_keys`, reading the
  keys again once it is held: instances starting or rotating at the same time could leave several active or pending
  keys, the extra ones never retired. Every read still settles what an unshared lock store or older keys may have
  left: all but the last activated are retired, and all but the oldest pending removed, the same way on every
  instance.
- The modules `totp` and `oidc` no longer keep their secrets in clear without being told to: a missing key, or a key
  without the KeyManagement component, kept the TOTP secrets and the private signing keys in clear in the database.
- `SecondFactorListener` opens only the routes it names exactly and those of `open_routes`: every route whose name
  began with `_`, `phil_identity_provider_challenge`, `phil_identity_provider_code` or
  `phil_identity_provider_passkey_login` was reachable before the second step of a sign-in.
- A new or reset password closes the other sessions and the tokens issued in them, and `AccountUser::isEqualTo()`
  ends a session signed in before the change: a session stolen before the password changed stayed signed in.
- `Accounts::resetPassword()` sets the password through `AccountRepository::apply()`, only while the account still has
  the hash and the date the link was signed over: two requests presenting the same reset link at the same time could
  both set a password.
- `Accounts::recordFailedSignIn()` counts through `AccountRepository::apply()`: failed sign-ins at the same time could
  each write a stale count, delaying the lock.
- `Sessions` revokes the tokens of a session, then closes it, in one transaction: a failure between the two left the
  session closed and some of its tokens active, with no way to finish.
- Opening the link of `/verify-email` verifies nothing: the scanners of mail services that open links verified the
  address in the person's place.
- `Tokens::bearer()` refuses the tokens of a disabled or removed client: userinfo kept answering a client that was
  disabled.
- `prompt=select_account` is refused with `invalid_request` and no longer offered by the discovery document: the
  provider showed no account chooser and issued the code for the account signed in.

## 0.1.0-alpha - 2026-11-15

### Added

- `PhilIdentityProviderBundle` and its configuration `phil_identity_provider`: one module per method — `accounts`,
  `password`, `passkeys`, `totp`, `recovery_codes`, `login_link`, `sms`, `sessions`, `step_up`, `external`, `oidc` —,
  each with its routes, loaded by the route loader of type `phil_identity_provider`, its tables, mapped for Doctrine
  only when it is on, and its pages; Argon2id prepended for the accounts' passwords.
- Accounts (`Accounts`, `Account`): registration that answers the same for a known address, addresses verified by
  links signed with the `SignatureHasher` of Symfony Security (`SignedLinks`, `AccountLinks`), the name, the address and
  the password changed from the account page, failed sign-ins counted towards a progressive lock (`LockoutPolicy`).
- Passwords checked by `phil/passwords` (`PasswordRules`): 8 to 4096 characters, a minimum score of the strength
  estimator with the account's address and name as first guesses, and, when turned on, absence from Pwned Passwords by
  k-anonymity; reset by a link signed over the password hash and the date of its last change.
- Passkeys (`Passkeys`, `RelyingParty`): the WebAuthn ceremonies with a bounded CBOR reader (`Cbor`), the authenticator
  data, COSE keys of ES256, RS256 and EdDSA, the client data, the counter that must move forward, a list to rename and
  remove from, the last way to sign in kept; the authenticator `PasskeyAuthenticator` and the Stimulus controller
  `passkey`.
- The authenticator application (`SecondFactors`, `Totp`, RFC 6238) and recovery codes (`RecoveryCodes`), each code
  accepted once; the second step of a sign-in (`SecondFactorListener`, `OneTimeCodeAuthenticator`).
- Sign-in links through the `login_link` authenticator of Symfony Security (`LoginLinkController`).
- The verification of a phone number by a code sent through the port `SmsSender`, by the Notifier component's texter
  by default (`PhoneVerification`, `NotifierSmsSender`).
- Step-up on the sudo mode of Symfony Security 8.2: `PHIL_STEP_UP` (`StepUpVoter`), which asks for a re-authentication
  with `requestReAuthentication()`, the proofs of each method stated with `AuthenticationMethodBadge` (RFC 8176), the
  re-authentication entry point and page.
- Devices and sessions (`Sessions`, `AccountSession`, `SessionListener`): a row per signed-in session, closed one by
  one or all at once from another device, closed with the provider's tokens issued in it; a sign-in from a new device
  marked risky and warned by email.
- Federated identities through the port `ExternalProvider` (`ExternalIdentities`, `ExternalAuthenticator`): an identity
  linked to one account, never merged on an address its provider did not verify.
- The OpenID Connect provider (`Authorization`, `Tokens`, `SigningKeys`, `ClientRegistry`): discovery, a key set whose
  keys are published before they sign and kept after they retire, the authorization code flow with PKCE S256
  (`AuthorizationRequestParser`) — required of every client unless a confidential one is registered without, and a
  verifier refused for a code issued without a challenge —, the authorization request kept as the firewall's target
  path through any sign-in, ID tokens and access tokens (RFC 9068), refresh tokens rotated with reuse detection,
  userinfo with the access token in the header or a form body (RFC 6750), revocation (RFC 7009), introspection
  (RFC 7662), RP-initiated logout, consent per client, the issuer in the authorization response (RFC 9207).
- JSON Web Signatures through `web-token/jwt-library` (`Jws`, `PrivateKey`): RS256, ES256 and EdDSA keys as JSON Web
  Keys, tokens bounded before the library reads them, verified with the one algorithm of the key their `kid` names;
  the benchmark `JwsBench`.
- The commands `phil:identity-provider:client:create` (with `--pkce-optional`), `client:list`, `client:disable`,
  `rotate-keys` and `purge`.
- Doctrine and memory stores of every module, tested on SQLite, MySQL 8.4 and PostgreSQL 17.
- The audit trail through `phil/audit-bundle` when it is installed (`AuditBundleRecorder`), the events `IdentityEvent`
  with identifiers only, the secrets sealed by the KeyManagement component when a key is configured
  (`KeyManagementSecretCipher`), the emails through the Mailer component (`MailerAccountMailer`).
- Templates drawn with the recipes of the kit, in English and French, and the fuzz targets of the readers.
- The OpenID Foundation's conformance suite in Docker (`tests/Conformance`): a compose file pinned to a release of the
  suite, the application it plays against, and `run.sh`, which plays the Basic OP and Config OP plans.
- The documentation in `doc/`, one file per topic, indexed by the README, with the threat model and the reviewer guide.
- The Flex recipe under `recipe/0.1`: the bundle registered, its configuration with the optional modules off, its routes.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
