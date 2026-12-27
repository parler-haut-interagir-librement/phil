# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/identity-client-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.5.0-alpha.

### Security

- **Breaking**: a sign-in whose `act` claim (RFC 8693) names someone acting for the user is refused by default, before
  the provisioner is called, and logged as a warning. It was accepted, and nothing showed that the user was not the one
  signing in. The claim is read in the ID token, and in the answer of the UserInfo endpoint when the claims come from
  there. Turn `delegation.enabled` on to accept these sign-ins.
- A session ends when its renewed ID token names an actor other than the one who signed in.

### Added

- `delegation.enabled`: accepts a sign-in in which someone acts for the user. The log then says who signed in on whose
  behalf, `UserSignedIn` gains `actor`, and the security token keeps `phil_identity_client_actor` and
  `phil_identity_client_actor_issuer`. See [Acting for someone else](doc/delegation.md).
- `LocalSessionEndReason::DelegationRefused`.

### Fixed

- The challenge of RFC 9470 a script gets in place of a redirect carries `Vary: Accept`, so that a cache keeps the two
  answers apart.

## 0.4.0-alpha - 2026-12-26

### Changed

- **Breaking**: a level with a `max_age` is judged on the instant the provider says it authenticated the user. A sign-in
  without `auth_time` no longer reaches it, nor does a proof the application asks for itself. Each authorization request
  now asks for `auth_time`, in the `claims` parameter, when a level has a `max_age` and `elevation.max_age` is not set.
- **Breaking**: with `saml`, `elevation.required_level` applies to the SAML sign-ins: a context the scale does not list,
  or below the level, is refused. Declare the contexts of your identity providers in `elevation.levels`.
- With `saml`, the session cap ends the SAML sessions too.
- After a token refresh whose answer was lost, the session gives its refresh token up: a new sign-in is needed once the
  access token expired, instead of another try.
- The development requirements name `phil/bench`, which runs the benchmarks.
- The development requirements take `phil/saml-sp` 0.3, and no earlier version.

### Added

- `back_channel_logout.ended_session_ttl`: how long a session the provider ended is remembered.

### Security

- Refuses `spomky-labs/pki-framework` before 1.6.5, which `web-token/jwt-library` installs: the earlier versions have
  advisories, the last one `GHSA-p4fv-3wh4-fgcj` of 2026-12-23, by which a chain of certificates costs seconds of CPU.
- Refuses `phil/saml-sp-bundle` before 0.3, its latest security release, when installed; earlier versions are no longer
  accepted.
- A level with a `max_age` was granted without a recent authentication when the provider sent no `auth_time`: the
  sign-in itself was taken for the proof, even one the provider answered in silence.
- Without a session cap, a session the provider ended was accepted again after a day. Its end is now remembered for 30
  days, or for `ended_session_ttl`.
- A logout token whose session could not be recorded as ended was acknowledged, and refused when delivered again. The
  end is now recorded first, and the token refused without using its `jti` when the pool did not keep it.
- `elevation.required_level` and the session cap did not apply to the sign-ins of `phil/saml-sp-bundle`.
- An account `UserProvisioner::find()` no longer finds stayed signed in when another user provider of the application
  accepted the same class.
- A refresh token could be presented twice after a lost answer, which a provider takes for a theft.
- During an impersonation, `LocalSessionEnded` named the person impersonated, without the provider session.

## 0.3.5-alpha - 2026-12-22

### Security

- Refuses `phil/saml-sp-bundle` before 0.2 when it is installed: 0.2.0-alpha, released beside this version, is a
  security release, which accepts a SAML logout request only once. The development requirements take it and
  `phil/saml-sp` 0.2, and no earlier ones.

## 0.3.4-alpha - 2026-12-16

### Security

- Requires `symfony/cache`, `symfony/http-client`, `symfony/http-foundation`, `symfony/http-kernel`,
  `symfony/security-bundle`, `symfony/security-core` and `symfony/security-http` 8.2.2: the security releases of Symfony
  of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted. The advisories fixed:
  `symfony/cache` `CVE-2026-149635` (high) and `CVE-2026-149637` (high); `symfony/http-client` `CVE-2026-151740` (high),
  `CVE-2026-149624`, `CVE-2026-149625`, `CVE-2026-149634`, `CVE-2026-149651`, `CVE-2026-149652`, `CVE-2026-151737`,
  `CVE-2026-151741` and `CVE-2026-149626`; `symfony/http-foundation` `CVE-2026-149603` (high), `CVE-2026-149628` (high),
  `CVE-2026-151726` (high), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` and
  `CVE-2026-150267`; `symfony/http-kernel` `CVE-2026-149617` (high), `CVE-2026-149618`, `CVE-2026-149623`,
  `CVE-2026-149630`, `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and `CVE-2026-151743`;
  `symfony/security-bundle` `CVE-2026-149632` (high), `CVE-2026-149612` and `CVE-2026-149650`; `symfony/security-core`
  `CVE-2026-149612`, `CVE-2026-151742` and `CVE-2026-149627`; `symfony/security-http` `CVE-2026-149632` (high),
  `CVE-2026-149629`, `CVE-2026-151728` and `CVE-2026-151739`.

## 0.3.3-alpha - 2026-12-08

### Security

- Requires `web-token/jwt-library` 4.3.1 or later, which fixes three advisories: ECDH-SS no longer reads an RSA private
  key of a key set as an elliptic curve scalar, PS256, PS384, PS512, RSA-OAEP and RSA1_5 no longer cost seconds without
  GMP, and the shared headers of a JSON JWE are no longer processed again for each recipient; earlier versions, 4.2
  included, are no longer accepted.

## 0.3.2-alpha - 2026-12-01

### Security

- Requires `web-token/jwt-library` 4.2.6 or later, which fixes the advisories published on 2026-10-30 and 2026-11-08:
  the length of an AES-GCM tag, the key sizes of `dir`, AES key wrap and RSA, the timing of RSA-OAEP and RSA1_5, the
  cost of a crafted token, and decryption keys in stack traces; earlier versions are no longer accepted.

## 0.3.1-alpha - 2026-11-27

### Added

- `saml`, off by default: the sign-ins of `phil/saml-sp-bundle` handed to the `UserProvisioner`, so that people signed
  in through the SAML identity provider of their organisation land in the same accounts, created at their first
  sign-in. `ProvisionedSamlAccounts`, the `phil_identity_client.saml_accounts` service, is named in
  `phil_saml_sp.accounts`; its subject is `<key>|<identifier>`, its issuer the entity ID of the identity provider, and
  the fields of the assertion become claims of the OpenID Connect names, filtered by `claims`. An email address only
  reaches the provisioner from an identity provider of `saml.verified_email_from`. See [SAML accounts](doc/saml.md).

## 0.3.0-alpha - 2026-11-24

A level every sign-in has to reach, and a cold-start floor of the replay store. See
[Step-up](doc/step-up.md#the-required-level) and [Logout](doc/logout.md#the-cold-start-floor).

### Added

- `elevation.required_level`, the assurance level every sign-in and every session has to reach: its classes are asked
  for in the `acr_values` of each authorization request, a sign-in whose `acr` does not reach it fails with
  `AssuranceLevelNotReachedException`, and a session below it, such as one begun before the requirement was raised,
  is ended. `AssuranceLevels::required()`, `reachesRequired()` and `requestedClasses()` expose it.
- `back_channel_logout.cold_start_floor`, off by default: the `ReplayFloor` port and `CacheReplayFloor`, a sentinel
  without expiry in the pool of the replay store. A pool found without it was emptied, and the floor becomes that
  instant: a logout token whose `iat` precedes the floor is refused before its `jti` is looked up, and a local session
  signed in before it is ended with `SessionPredatesReplayFloorException`. `not_before` sets a floor of its own, such as
  a key rollover at the provider, in force once reached.
- `SessionRequirementsListener`, which ends the sessions the required level or the floor no longer admits, and the
  `LocalSessionEndReason` cases `AssuranceNotReached` and `ReplayFloor`.
- The security token records when the application signed the user in, under `TokenAttribute::SIGNED_IN_AT`.

### Changed

- `SignInListener` and `ReplayGuardedBackChannelLogout` take the assurance scale and the replay floor as optional last
  arguments.
- [Security](doc/security.md) says that the `oidc_login` authenticator checks the `iss` of the authorization response
  (RFC 9207) against the mix-up attack, and functional tests prove it through the bundle's firewall: the issuer of the
  provider signs in; another issuer, or a missing `iss` from a provider that announces
  `authorization_response_iss_parameter_supported`, is refused before the code is exchanged. The functional tests empty
  the `cache.security.discovery` pool when they boot their kernel.
- The development requirements ask for the latest minor of each dependency (`phpbench/phpbench` 1.7,
  `symfony/http-client-contracts` 3.8).

## 0.2.1-alpha - 2026-11-18

The replay guard renews its lock before it writes a claim. See
[Token refresh](doc/token-refresh.md#lock-lifetimes).

### Security

- `CacheReplayStore::claim()` renews its lock and checks it is still its own before it writes the claim, and refuses
  the claim otherwise: a pool read that outlasted the lock's five seconds let another request take the lock and claim
  the same identifier, so that one logout token could be accepted twice. A lock that cannot be released is left to
  expire.

## 0.2.0-alpha - 2026-11-17

A logout token whose claim the pool did not keep is refused, and
`RefreshOutcomes::publish()` returns whether the store kept the outcome.

### Added

- `RefreshStatus::Pending`: a request is renewing the tokens, or did and could not share the result; the tokens stay as
  they are, and the refresh token is never presented again.

### Changed

- `RefreshOutcomes::publish()` returns a `bool`: a store of the application's own answers whether it kept the outcome.

### Security

- `CacheReplayStore::claim()` refuses a claim the pool did not keep, its `save()` answering `false`: the logout token
  was accepted without its `jti` being remembered, so that it could be replayed until it expired.
- `SerializedTokenRefreshListener` publishes a pending outcome before it calls the provider, and does not call it when
  the pool does not keep that outcome; when the result is then lost, the pending outcome keeps the requests holding the
  previous refresh token from presenting it again. A rotation whose result the pool did not keep let those requests
  present the rotated token, which a provider detecting reuse answers by revoking the whole family.

## 0.1.1-alpha - 2026-11-14

### Fixed

- `SerializedTokenRefreshListener` dispatches `TokensRefreshed` and `RefreshTokenRejected` once the outcome is
  published, applied to the session and the lock released. A subscriber that threw used to leave the rotated tokens
  unpublished, so that a request still holding the previous refresh token presented it again to a provider that had
  already rotated it; a subscriber throwing an `AuthenticationException` also turned a rotation into an unreachable
  provider. The exception of a subscriber still reaches the caller, after the fact.

## 0.1.0-alpha - 2026-11-12

### Added

- `PhilIdentityClientBundle`, extension alias `phil_identity_client`, which composes the `oidc_login` authenticator of
  a declared firewall: issuer, client id, one of a client secret, a private key or a public client, scopes, kept
  claims, one pinned signature algorithm, the `sub` claim as the identifier, PKCE with `S256`; a session fixation
  strategy of `none` refused at build.
- `NativeAuthenticatorPass`, which stops the build when a native service of `oidc_login` the bundle builds on is
  missing, or when the authenticator of the firewall no longer uses PKCE with `S256` or no longer checks the signature
  of the ID token.
- `UserProvisioner`, the port that turns a `VerifiedIdentity` into the user of the application, with
  `StatelessUserProvisioner` as its default and `IdentityUserProvider` as the user provider of the firewall. An
  `email` or a `phone_number` the provider does not state as verified is left out of the identity.
- The tokens the features turned on have no use for are dropped from the session.
- `ReturnToPolicy` and `DeclaredOriginsReturnToPolicy`: a local `return_to` read with the WHATWG parser, kept in the
  session, never sent to the provider, and discarded in favour of the landing page when refused.
- `ReplayGuardedBackChannelLogout`, on the native endpoint, with the `ReplayStore` port and `CacheReplayStore`: each
  `jti` accepted once, for 24 hours by default; a refused token logged without its detail.
- `EndedSessionListener`, which invalidates the local session of an ended provider session, and `SessionCapListener`,
  with a cap of 12 hours by default measured from the start of the session at the provider.
- `AssuranceLevels`, `AssuranceVoter` granting `OIDC_ASSURANCE:<level>`, `acr_values` on the authorization request,
  `ElevationAttempts` against a provider that declines, and `AssuranceChallengeListener` answering a script with the
  challenge of RFC 9470.
- `SerializedTokenRefreshListener`, in place of the native refresh listener, with the `RefreshOutcomes` port and
  `EncryptedRefreshOutcomes`: one refresh at a time per refresh token, the other requests applying its result; a
  revoked family invalidates the whole local session.
- The events `UserSignedIn`, `ProviderSessionEnded`, `LocalSessionEnded`, `ElevationRequested`, `ElevationRefused`,
  `TokensRefreshed`, `RefreshTokenRejected` and `ReturnToDiscarded`, which carry identifiers only.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
