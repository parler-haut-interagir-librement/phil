# Threat model

What the bundle defends against, how, and what it leaves to the application. A security review by someone who did not
write the code comes before the bundle is used in production, against this page and the
[reviewer guide](security-review.md).

## Assets

| Asset | Where it lives | What protects it |
|---|---|---|
| Password hashes | `phil_identity_account` | Argon2id; never logged, never in an event. |
| Passkey public keys and counters | `phil_identity_passkey` | Public by nature; the counter must move forward. |
| TOTP secrets, recovery code hashes | `phil_identity_totp`, `phil_identity_recovery_codes` | Secrets always encrypted by the `SecretCipher` (KeyManagement component), the account as authenticated data: the module refuses to start without a key, and a secret in clear opens no code; codes keyed with `secret`. |
| Sessions | `phil_identity_session` and the PHP session | Rows closed remotely; Symfony Security migrates the session at sign-in. |
| The provider's private signing keys | `phil_identity_signing_key` | The private JSON Web Key sealed by the `SecretCipher`, bound to its `kid`; it never leaves the server. |
| Codes, access and refresh tokens | `phil_identity_code`, `phil_identity_token` | Only their SHA-256 or their `jti` is kept; short lives; rotation with reuse detection. |
| Client secrets | `phil_identity_client` | 256 random bits, kept as their SHA-256, compared in constant time. |
| The link between people and federated identities | `phil_identity_linked` | Never merged on an address the provider did not verify. |

## Trust boundaries

1. **The browser to the bundle's pages and the authorization endpoint.** Everything in a query, a form or a cookie is
   untrusted: parameters are bounded (`AuthorizationRequestParser::MAX_PARAMETER`), forms carry CSRF tokens, the
   redirect address is checked before anything is sent back.
2. **Clients to the token, userinfo, revocation and introspection endpoints.** A client is authenticated before its
   request is read; a bearer token is a JSON Web Token whose signature, issuer and row are all checked.
3. **Authenticators to the WebAuthn ceremonies.** CBOR, authenticator data, client data and COSE keys are read by
   phil/webauthn's bounded readers, before any cryptography.
4. **The bundle to `web-token/jwt-library`.** Every JSON Web Signature the provider writes or reads goes through the
   library: `JWKFactory` creates the keys, `JWSBuilder` signs, `JWSVerifier` verifies with an `AlgorithmManager` that
   holds the one algorithm of the key, `CompactSerializer` reads and writes the compact form. The bundle bounds untrusted
   input before the library sees it (see "Token forgery" below) and registers neither `none` nor any HMAC algorithm.
5. **The bundle to OpenSSL and libsodium.** The library signs with OpenSSL (RS256, ES256) and libsodium (Ed25519); the
   signatures of passkeys are verified by `Domain\WebAuthn\PublicKey` on the same extensions.
6. **The bundle to the database and the KeyManagement component.** The database is trusted for integrity, not for the
   secrecy of what the `SecretCipher` seals.

## Credential attacks

| Threat | Defence |
|---|---|
| Guessing passwords online | The firewall's `login_throttling` per address and per identifier and address; with `login_limiter`, per identifier whatever the address too, against guessing spread over many addresses; the progressive lock per account, counted under a lock of its row and checked before the password, refused as a wrong password would be; passkeys still sign a locked account in. |
| Holding an account's sign-ins back | The count per identifier and the progressive lock can be spent by anyone who knows an address; the lock refuses the password only, the count lasts its interval, and `login_limiter.account_max_attempts` is kept well above the other limits. `lockout: false` removes the lock and leaves guessing to `login_limiter`, which refuses attempts, not the account. |
| Choosing one's own address | The addresses counted are the ones Symfony sees: `framework.trusted_proxies` and `framework.trusted_headers` name the proxies only, so that no client sets its address by a header. |
| Weak or breached passwords | `phil/passwords`: strength estimator with the account's own data as first guesses; Pwned Passwords by k-anonymity when turned on. |
| Stolen password database | Argon2id; no password in a log, a message or an event. |
| Phishing | Passkeys: the browser signs only for the relying party; origins checked. |
| Replayed TOTP code | The counter accepted is kept, read again and held before it is saved; a code verifies once, even presented by two requests at the same time. |
| Cloned authenticator | The signature counter must move forward when the authenticator keeps one. |
| Malformed authenticator answers | Bounded CBOR reader: depth, items and lengths checked before allocation; fuzzed. |
| Account enumeration | Registration, password reset and sign-in links answer the same for known and unknown addresses; the registration limit per address counts known and unknown addresses alike. A password sign-in with an unknown address and a registration with a known one hash the password as the other case does, so that they take as long. The emails, the lookup and signature of a reset or of a sign-in link, and all of a registration but its checks — the new account's row included — wait until the response is out (`kernel.terminate`), so that the reset, sign-in link and registration forms answer a known and an unknown address in the same time. A locked or disabled account has its stored hash checked before it is refused, with the message of a wrong password; an invitation to the passkey, the same for everyone, stands where the message of the lock used to suggest it. |
| A link that points to another host | The links of the emails are built on `public_origin`, never on the `Host` header of the request; without it, `framework.trusted_hosts` refuses a forged host, and in the `prod` environment the bundle refuses to boot when neither is set. |
| Mass registration | Registration counted per client address and per address typed, and one verification email per address in each `resend_delay`, by default. |
| Guessing the code of the second step | Wrong codes are counted on the account, under a lock of its row and before the code is checked: signing in again, from another session or another network, starts no new count. From the tenth in a row (`totp.lockout`), no code is read for a wait that doubles up to an hour, and the person is told by email; only a right code clears the count, never the password. A passkey still signs in. Five wrong codes in a row also sign the session out. Whoever knows the password can hold the codes back this way: a new password shuts them out. |
| Reused links | Links signed over the properties they change — the address and its verification for a verification link; the address, the password hash and its date for a reset link; the address, the one that waits and the date of the password for a change of address —, so each works once with nothing stored; a reset link sets its password under a lock of the account's row, so two requests at once cannot both use it. With `links.mode: stored`, each link also has a token stored as a keyed hash, consumed once by a counted delete and revocable; a copy of the table opens no account. |
| A sign-in address nobody reads | A new address waits in `pending_email` until the link sent to it is followed: until then the account signs in, and receives its reset links, at the former one, and the passkey provider is sent the address in use. Once the change is made, the former address is told. The change needs a recent proof of the strongest method (`PHIL_STEP_UP`). |
| Two accounts for one mailbox | The canonical form of the sign-in address is unique; with `accounts.strip_subaddress`, `ana+x@` and `ana@` are one mailbox. |
| An authenticator of a make the site refuses | With an attestation conveyance, a `packed` statement is verified up to the trusted roots; the policy refuses makes, attestations below `trusted`, or synced passkeys. Without `require_trusted`, an AAGUID is what the authenticator claims. |
| A link or a code read from a message queue | The links of verification, reset and sign-in and the codes sent by text message are handed to the mail and SMS transports in the process of the request — the emails once its response is out —, never to Messenger: no queue, failure transport or backup holds them. The emails turn off the provider's tracking of opens and clicks. See [Why account emails and SMS never go through Messenger](links-and-sms.md#why-account-emails-and-sms-never-go-through-messenger). |
| A link opened by a mail scanner | `/verify-email` and `/confirm-email` only show a page that asks to confirm; the address is verified, or the change made, by the form it posts, with a CSRF token. A sign-in link is consumed by POST only: the bundle sets `check_post_only` on its authenticator, and following the link shows a page whose button submits it, so a scanner that follows it neither burns its single use nor receives the session. That form carries a CSRF token of the session, checked before the link is consumed: another site cannot sign a visitor in to its own account. |

## Session attacks

| Threat | Defence |
|---|---|
| Session fixation | Symfony Security migrates the session at sign-in. |
| A stolen device | Sessions closed from another device take effect at the next request; tokens issued in them are revoked, then the session closed, in one transaction. The remember-me cookies of the account end with them when the firewall signs them over `sessionGeneration` (see [remember-me](sessions.md#remember-me)); otherwise a copied cookie signs in again. |
| A stolen session cookie used later | A session closes after `sessions.idle_timeout` seconds without a request (two hours by default) and `sessions.max_age` seconds after it opened (twelve hours by default), with its tokens. |
| A session past its bounds kept alive by refresh | A refresh token bound to a session touches it: past `sessions.idle_timeout` or `sessions.max_age`, the refresh closes the session, revokes its tokens and is refused, even when its browser never comes back; no refresh token of a session expires after `sessions.max_age`. A refresh counts as the activity of the session, so a client in use keeps it open up to `sessions.max_age`, never past it. |
| Someone who registered the address of another person first | They may ask for a change of address, or add a passkey, a second factor or a linked identity, before the owner resets the password. A new password drops the change that waits and ends its link; a reset that proves the address for the first time removes every other way in, in the same transaction. An account already verified keeps its other ways in: the page lists them after the reset. |
| A stolen session after a password change | A new or reset password closes the other sessions and their tokens; `AccountUser::isEqualTo()` compares the password hash, so a session signed in before the change ends at its next request. |
| A session opened long ago used for a sensitive action | `PHIL_STEP_UP` asks for a recent proof of the strongest method. |
| A remembered session answering `max_age` | A session that holds no proof, such as one restored by `remember_me`, signs in again when a client asks for `max_age`. |
| A second factor skipped | The second step is enforced on every request until a strong proof is on the token; only routes named exactly stay open — the challenge, its code, the sign-in with a passkey, the logout of OpenID Connect and `open_routes` —, no prefix. A request that signs in on its own, by a remember-me cookie or HTTP Basic, is sent to the challenge as it signs in; and the provider gives no code to an account with an application whose session proved no second factor. |
| Cross-site request forgery | Every form and script request carries a CSRF token; logout from a link asks to confirm. A federated identity is linked to a signed-in account only through the form of its account page, after a recent proof. |

## Provider attacks

| Threat | Defence |
|---|---|
| Open redirect, code theft through a redirect address | Exact match with a registered address, read by `phil/url`; errors about the client shown, not redirected. |
| Code interception or injection | PKCE S256 required of every public client and, by default, of every confidential one; a code issued without a challenge refuses a verifier at the token endpoint (RFC 9700, section 2.1.1); codes hashed, short-lived, used once, reuse revoking the family. |
| Refresh token theft | Rotation by one conditional write, with reuse detection revoking the family, even between two requests at the same time; a refresh token bound to its session by default, refused once the session ends. See [Token families](#token-families). |
| Client impersonation by a stolen secret | `private_key_jwt`: the client keeps a private key the provider never sees; `oidc.client_authentication.methods` can refuse secrets altogether. |
| A client assertion replayed | `jti` recorded until the assertion expires, the skew added, under a key that refuses the second of two requests at once; `exp` required and at most `assertion_max_lifetime` ahead; `aud` the issuer alone, as a string (draft-ietf-oauth-rfc7523bis), the token endpoint and the array form only behind `legacy_assertion_audiences`, never an address built from the `Host` header. |
| A token used at another resource | A token names its resource in `aud`, a resource the client registered; userinfo refuses a token of another audience and every token of the `client_credentials` grant. |
| Token forgery | Asymmetric signatures only — RS256, ES256, Ed25519. Before the library: a token of at most `Jws::MAX_LENGTH` bytes, three parts, a header and claims that are JSON objects of bounded depth, a header naming an algorithm and a `kid`, no `crit` and no `b64`. Then the `kid` must name a published key, the header's algorithm must be the key's own `alg` (`EdDSA`, the name RFC 9864 deprecates, read as `Ed25519` on both sides), and the library verifies with that algorithm alone: `none`, HMAC and algorithm confusion are refused. |
| Keys too weak or of the wrong kind | New keys: RSA of 3072 bits, P-256, Ed25519, made by `JWKFactory`. A key read back from the store must match the type and curve of its algorithm and hold every private member; an RSA modulus under 2048 bits is refused. |
| Request objects | Not accepted: `request` and `request_uri` are refused with `request_not_supported` and `request_uri_not_supported` before anything reads them. The one JSON Web Token a client sends is a client assertion, bounded like every token before the library sees it, and verified only with a public key the client registered. |
| Mix-up between providers | The issuer in the authorization response (RFC 9207). |
| Several keys active at once | The first key and each rotation under one shared lock; extra active or pending keys settled at every read. |
| A private signing key copied from the server | The keys of the database are sealed under `secrets.kms_key`, key files may be sealed too, and the source `service` keeps the key in a hardware security module that only signs. A loaded key stays in the memory of the process, as every key that signs does. |
| Key compromise | Rotation with publication before use; `rotate-keys --now`; private keys sealed by the KeyManagement component when configured. |
| A client reading another client's tokens | Introspection and revocation answer only for the asking client's tokens. |
| A disabled account keeping its access | Introspection answers `active: false` for the tokens of a disabled account, as userinfo refuses them. |
| A delegation outliving its end, or one account acting through a long chain | The actors of a code or token are stored with it and checked again at each exchange, refresh, introspection and userinfo request: an actor disabled, a delegation the application's `Delegations` no longer allows, an account named twice or more actors than `oidc.actor_chain_limit` (1 by default), and the token is refused, a refresh revoking its family. Without a `Delegations` service, a token naming actors is refused. The `act` claim names each actor by its `sub` for the client, never its internal identifier with opaque subjects. The account acted for must have consented to the client itself; the erasure of an actor deletes the codes and tokens that name it. |
| A token exchanged to reach further than it was given | `oidc.token_exchange` is off by default. On, only a confidential client exchanges, only a token issued to it or for one of its resources, for one of its own resources, with no more scopes and no longer life; the new token shares the family and the session of the one exchanged, so that revoking or closing either ends both. An actor token is checked as a delegation is. |
| A disabled client keeping its access | A disabled client cannot authenticate to the token, revocation and introspection endpoints, and userinfo refuses the tokens issued to it. |
| A client left signed in after the session ended | With `oidc.backchannel_logout`, every client the session issued tokens to receives a signed logout token, tried again by Messenger until it answers; the message carries identifiers only, and the token is signed when sent. |
| A logout address used to reach the provider's network | The address is registered by the console, `https` and read by `phil/url`; no redirect is followed, and each attempt is bounded by `oidc.backchannel_logout.timeout`. |
| A client asking for an account chooser | The provider shows none: `prompt=select_account` is refused with `invalid_request` and is not in the discovery document, so no client takes the current account for a chosen one. |

## Token families

A family is every token issued from one authorization code, each rotation of its refresh token included. It is the unit
the provider revokes when it sees the sign of a theft.

| Threat | Defence |
|---|---|
| A stolen refresh token used after the client rotated it | The rotated token presented again revokes the family — the thief's tokens and the client's —, and `identity.oidc.token_reuse` is journaled with the family. |
| A stolen refresh token used before the client | The thief's refresh rotates the token; the client's next refresh presents the rotated token and revokes the family, the thief's new tokens with it. The thief keeps an access token until it expires, `oidc.access_token_lifetime`. |
| Two refreshes racing to rotate one token | One conditional `UPDATE` names the single winner; the other is a reuse. The tests play two requests interleaved and two database connections. |
| A code or refresh token presented again while the winner issues its tokens | The family is marked revoked (`phil_identity_revoked_family`) before its tokens are, and the request that issues tokens reads the mark once it saved them: whichever of the two writes first, the tokens of the winner are revoked with the family and the winner is refused. No lock is taken. The tests play the second request between the use of the grant and the save of the tokens, on each store. |
| A family surviving the end of its session | Closing the session revokes the tokens issued in it; a refresh token of a closed, purged or too old session is refused and revokes its family. |
| A revoked family replayed | A revoked refresh token is never active again: a replay is refused, without a new family. |

## Account linking

An external identity never merges into an account on an address its provider did not verify; on a verified one only
when the option is on and the account verified it too. Unlinking keeps a way to sign in.

## Privacy

The bundle keeps no address of a connection, a coarse device name only, no token of a federated provider. With
`oidc.subject.type: pairwise`, clients of different sectors receive different subjects for one account and cannot match
their people by it; with `public`, the internal identifier never leaves the provider. Its events and
audit rows carry identifiers, never an address, a name, a code or a secret.

`AccountErasure`, handed to `phil/privacy-bundle` when it is installed, gives out what the bundle holds of an account,
never a secret, and erases it: sessions closed with the back-channel logout, tokens revoked and deleted, passkeys,
second factors, linked identities, addresses and consents deleted, and the account emptied — closed, its address
replaced by one under `erased.invalid` — with its row and identifier kept for the journal and the other bundles (see
[Erasure and export](accounts.md#erasure-and-export)).

## What the application keeps

The firewall's rate limits, the transport security (HTTPS, HSTS, secure cookies), the security headers, the secrets
vault holding `secret`, the database's access controls, the backups and how long they keep an erased account, the
erasure of what the audit trail and its own tables hold of a person, and the review of its own
templates when it replaces the bundle's.

## Open risks

| Risk | Why it stays | What reduces it |
|---|---|---|
| A confidential client registered with `--pkce-optional` | The OpenID Connect Basic profile lets a confidential client go without PKCE, and the conformance suite plays such a client. | Off by default; such a client sends a `nonce` with every request without a challenge, refused otherwise (RFC 9700, section 2.1.1), which the ID token carries back; a public client can never go without. |
| Secrets written before the key | Setting `secrets.kms_key` encrypts what is written from then on. A TOTP secret in clear opens no code, and a signing key in clear signs nothing: whoever could write the row would have chosen them. | Run `phil:identity-provider:seal-totp-secrets` and `phil:identity-provider:seal-signing-keys` right after the upgrade, which encrypt them; the backups taken before still hold the signing keys in clear, so rotate them (`rotate-keys --now`, then wait `oidc.retired_key_retention`). |
| The cost of RS256 | The library rebuilds the PEM of an RSA key at each signature: a few milliseconds per RS256 signature, against well under a millisecond for ES256 or Ed25519 (`tests/Benchmark/JwsBench.php`). A flood of token requests costs more processor time with RS256. | The firewall's rate limits on the token endpoint; `oidc.algorithm: ES256` or `Ed25519` where the clients support them. |
| `web-token/jwt-library` itself | A flaw in the library is a flaw in the provider. | One maintained library; its version follows the security advisories (`composer deps:audit`); untrusted input bounded before it. |
| Refresh tokens outlive the session | With `oidc.refresh_token_bound_to_session: false`, or without the module `sessions`, a refresh token lasts `oidc.refresh_token_lifetime` whatever happens to its session; a token issued without a session always does. | On by default: the end of the session refuses its refresh tokens and revokes their family; `sessions.max_age`, and `oidc.session_max_age` when set, bound them after the session opened, and a refresh past `sessions.idle_timeout` or `sessions.max_age` closes the session. |
| The winner of two exchanges or refreshes at once loses its tokens | The second of two requests presenting one code or one refresh token is refused as a reuse and revokes the family; the winner's tokens are revoked with it and the winner is refused too, whichever of the two writes first: a client that refreshes twice at once signs its person out. There is no grace period (RFC 9700, section 4.14.2). | The safe side of the race: a stolen token cannot win silently; the reuse is journaled as `identity.oidc.token_reuse`. A client refreshes once at a time. |
| A refresh that fails after its rotation signs its person out | `Tokens::refresh()` rotates the presented refresh token by its conditional write first, then issues the new tokens. When the issuance fails in between (the signing key out of reach behind its key management service, the database down), the old token is already spent and nothing is issued: the client's retry with it reads as a reuse, revokes the family and journals `identity.oidc.token_reuse`, and the person signs in again. Putting the rotation and the issuance in one transaction would keep the old token valid, but would hold the token's row locked while a remote key management service or HSM signs, making the other requests wait. | The failure is closed: nothing is granted to anyone, and the reuse detection stays one conditional write. The tests play a signing key out of reach after the rotation (`RefreshIssuanceFailureTest`). |
| Client assertions on several servers | A store of used assertions local to each server would accept one assertion once per server. | `phil_identity_assertion` lives in the provider's database, shared as the tokens are. |
| A change of address made by someone holding the session | Someone who holds a session and passes the step-up can confirm a new address they read: once made, the reset links go there. | The former address is told at once, with the address now in use; the step-up asks for the strongest method again. A new password, set before the link is followed, drops the change. The bundle offers no undo link: the owner contacts the site. |
| Certification | The suite runs locally; certification by the OpenID Foundation needs a provider at a public address. | Done before the provider is used in production; see [OpenID conformance](openid-conformance.md). |

## The review before production

The reviewer follows the [reviewer guide](security-review.md): the code of `Application\Jose`, `Domain\WebAuthn`,
`Domain\Oidc`, `Application\Oidc`, `Infrastructure\Security` and `Infrastructure\Http\Oidc` against this page, the
tests, the fuzz targets and the [OpenID conformance suite](openid-conformance.md), and files what they find privately as
the [security policy](../SECURITY.md) explains.
