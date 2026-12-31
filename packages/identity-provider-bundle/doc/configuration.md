# Configuration

The bundle's configuration lives under `phil_identity_provider`. Every option has a default but the few a module needs:
`passkeys.rp_id` and `passkeys.origins` for passkeys, `oidc.issuer` for the provider.

```yaml
# config/packages/phil_identity_provider.yaml
phil_identity_provider:
    secret: '%env(IDENTITY_SECRET)%'
    site_name: Example
    public_origin: 'https://example.com'
    modules:
        accounts: true          # always on
        password: true
        passkeys: true
        totp: true
        recovery_codes: true
        login_link: false
        sms: false
        sessions: true
        step_up: true
        external: false
        oidc: true
    login_route: app_login
    default_target: /
    open_routes: [app_logout]
    mailer: { from: accounts@example.com }
    password: { min_score: 2, breach_check: true }
    accounts: { id_generator: ulid }
    lockout: { threshold: 5, base: 60, max: 3600 }
    links: { mode: signed }
    passkeys: { rp_id: example.com, origins: ['https://example.com'] }
    oidc: { issuer: 'https://example.com' }
    secrets: { kms_key: identity }
```

## Common options

| Option | Default | What it does |
|---|---|---|
| `enabled` | `true` | Registers the bundle's services; `false` registers none. |
| `secret` | `%kernel.secret%` | Signs the links sent by email and keys the recovery codes; at least 32 characters, from the secrets vault. Without `previous_secrets`, changing it invalidates every link and recovery code: see [Rotating the secret](#rotating-the-secret). |
| `previous_secrets` | `[]` | The secrets `secret` replaced, newest first, seven at most, at least 32 characters each: the links and the recovery codes made under them still work, and nothing is made under them. |
| `site_name` | `PHIL` | The name in emails, in the authenticator application and on passkeys. |
| `store` | `doctrine` | `doctrine`, or `memory` for tests: emptied between requests. |
| `entity_manager` | `default` | The Doctrine entity manager of the tables. |
| `clock` | `clock` | Service id of the PSR-20 clock. |
| `layout` | `@PhilIdentityProvider/layout.html.twig` | The template the pages extend. |
| `kit_subdirectory` | `null` | Where the recipes of the kit are; the subdirectory of `ux_toolkit` when null. |
| `public_origin` | `null` | The canonical address of the site, such as `https://example.com`, that the links sent by email point to. Null takes the host of the request, which `framework.trusted_hosts` must then bound: in the `prod` environment the bundle refuses to boot when neither is set. See [Where the links point](accounts.md#where-the-links-point). |
| `accounts.id_generator` | `ulid` | What gives a new account its internal identifier: `ulid`, `uuid_v7`, or the id of a service implementing `AccountIdGenerator`. See [Identifiers](accounts.md#identifiers). |
| `accounts.strip_subaddress` | `false` | Whether the canonical form of an address leaves out its subaddress, `+news` in `ana+news@example.com`, so that one mailbox holds one account. See [Addresses](accounts.md#addresses). |
| `accounts.canonicalizer` | `null` | The id of a service implementing `AddressCanonicalizer`, in place of the bundle's; `strip_subaddress` is then its own. |
| `registration.enabled` | `true` | Whether anyone may register; `registration: false` closes it. |
| `registration.rate_limit.enabled` | `true` | Limits registration and the verification emails; `rate_limit: false` turns the limits off. See [Limiting the registrations](accounts.md#limiting-the-registrations). |
| `registration.rate_limit.per_ip.limit`, `.interval` | `10`, `1 hour` | Registrations per client address, or IPv6 /64 network, in each interval. |
| `registration.rate_limit.per_address.limit`, `.interval` | `5`, `1 hour` | Registrations per address typed, known or not, in each interval. |
| `registration.rate_limit.resend_delay` | `5 minutes` | The delay before another verification email goes to the same address. |
| `require_verified_email` | `false` | Whether an account signs in only once its address is verified. |
| `login_route` | `null` | The route of the sign-in form, offered for a re-authentication by password and after a failed external sign-in. |
| `default_target` | `/` | Where a sign-in by the bundle's authenticators goes when nothing asked for a page. |
| `open_routes` | `[]` | Routes reachable before the second step of a sign-in, by their exact names, such as the logout route; in development, `_wdt` and `_profiler` if the toolbar should show. Beside them, only the challenge, the code it posts, the sign-in with a passkey and the logout of OpenID Connect are open. |
| `mailer.from` | `null` | The sender of the emails; without it, nothing is sent and the events still are. |
| `audit` | `auto` | `auto` writes to `phil/audit-bundle` when it is registered with a `serializer`, `none` nowhere, or the id of an `AuditRecorder`. |
| `activity.log` | `auto` | Where the [recent activity](activity.md) page reads: `auto` reads `phil/audit-bundle` when the events are written there, `none` turns the page off, or the id of an `ActivityLog`. |
| `activity.days`, `activity.limit` | `90`, `50` | How far back the page reads, 1 to 3660 days, and the most events it shows, 1 to 500. |
| `secrets.kms_key` | `null` | The key of the KeyManagement component that encrypts TOTP secrets and private signing keys. With the module `totp`, null is refused; with `oidc` too, unless the signing keys come from files or from a service (`oidc.signing_keys.source`). A key without `symfony/key-management` is refused. |
| `secrets.encrypter`, `secrets.decrypter` | `key_management.encrypter`, `key_management.decrypter` | The services of the KeyManagement component. |

## Modules

| Module | Default | Needs | Tables |
|---|---|---|---|
| `accounts` | on, cannot be off | — | `phil_identity_account`, `phil_identity_address`; `phil_identity_link_token` with `links.mode: stored` |
| `password` | on | — | — |
| `passkeys` | off | `passkeys.rp_id`, `passkeys.origins` | `phil_identity_passkey` |
| `totp` | off | — | `phil_identity_totp`, `phil_identity_recovery_codes` |
| `recovery_codes` | off | `totp` | — |
| `login_link` | off | the firewall's `login_link` | — |
| `sms` | off | the Notifier component or `sms.sender` | — |
| `sessions` | on | — | `phil_identity_session` |
| `step_up` | on | the firewall's `re_authentication_entry_point` | — |
| `external` | off | a package implementing `ExternalProvider` | `phil_identity_linked` |
| `activity` | on when there is a log to read | `activity.log`: `phil/audit-bundle` written to, or an `ActivityLog` | — |
| `oidc` | off | `oidc.issuer` | `phil_identity_client`, `phil_identity_consent`, `phil_identity_code`, `phil_identity_token`, `phil_identity_signing_key` |

## Options of each module

| Option | Default | What it does |
|---|---|---|
| `password.min_score` | `2` | The lowest score of the strength estimator of `phil/passwords`, 0 to 4. |
| `password.breach_check` | `false` | Whether a new password is looked up in Pwned Passwords, by k-anonymity: only five characters of its SHA-1 leave the server. |
| `password.strength_meter` | `false` | Whether the forms that choose a password show the meter of the `password-strength` recipe of the Symfony UX Toolkit, which the application installs; a hint that never refuses. See [Accounts](accounts.md). |
| `password.http_client` | `http_client` | The HTTP client of the breach check. |
| `password.semaphore.enabled` | `true` | Caps the password hashes and checks of the accounts computed at once on each server; `semaphore: false` turns the cap off. See [The cap on password checks](accounts.md#the-cap-on-password-checks). |
| `password.semaphore.slots` | `4` | How many hashes run at once, 1 to 256: about the number of processor cores. |
| `password.semaphore.wait` | `3.0` | How long a hash waits for a slot, in seconds, before the sign-in is refused with `password.busy`. |
| `password.semaphore.lock_factory` | `null` | A `LockFactory` service on a store local to each server; null keeps flock files in the temporary directory. |
| `lockout.enabled` | `true` | Whether failed password sign-ins lock the account; `lockout: false` counts them and locks nothing, and leaves guessing to `login_limiter`. See [The lock](accounts.md#the-lock). |
| `lockout.threshold` | `5` | Failed password sign-ins in a row before the first lock. |
| `lockout.base` | `60` | Seconds of the first lock, doubled at each further failure. |
| `lockout.max` | `3600` | The longest lock. |
| `login_limiter.enabled` | `false` | Registers `phil_identity_provider.login_limiter`, the limiter the firewall's `login_throttling` names with its option `limiter`; needs `symfony/rate-limiter`. See [Limiting the sign-ins](accounts.md#limiting-the-sign-ins). |
| `login_limiter.max_attempts` | `5` | Sign-ins per identifier and address in each interval. |
| `login_limiter.network_max_attempts` | `25` | Sign-ins per address, or IPv6 /64 network, in each interval. |
| `login_limiter.account_max_attempts` | `50` | Sign-ins per identifier in each interval, whatever the address. Anyone who knows the identifier can spend it. |
| `login_limiter.interval` | `15 minutes` | The window of the counts. |
| `login_limiter.cache_pool` | `cache.rate_limiter` | The cache pool of the counts, shared by every server: in the `prod` environment, a pool local to each server fails the container build. |
| `login_limiter.lock_factory` | `null` | A `LockFactory` on a shared store, so that two sign-ins at once both count. |
| `login_limiter.single_server` | `false` | Accepts in the `prod` environment a cache pool local to the server, for an application on one server. |
| `links.verify_lifetime` | `86400` | Seconds a link that verifies an address lasts. |
| `links.reset_lifetime` | `3600` | Seconds a link that resets a password lasts. |
| `links.mode` | `signed` | `signed`: nothing is stored, a link works until it expires or its account changes; `stored`: the link carries a random token whose keyed hash is stored, used once and revocable. See [Stored links](accounts.md#stored-links). |
| `passkeys.rp_id` | `null` | The relying party identifier: the registrable domain of the site, such as `example.com`. |
| `passkeys.rp_name` | `null` | The name the authenticator shows; the site name when null. |
| `passkeys.origins` | `[]` | The origins the pages are served from, such as `https://example.com`. |
| `passkeys.require_user_verification` | `false` | Whether a passkey must verify the person by a PIN or a biometric. |
| `passkeys.attestation.conveyance` | `none` | The attestation asked of the browser: `none` reads no statement; `indirect`, `direct` or `enterprise` read the statements of the format `packed`. See [Attestation](passkeys.md#attestation). |
| `passkeys.attestation.trusted_roots` | `[]` | The PEM files of the root certificates a `packed` statement may chain to, read when the container is built. |
| `passkeys.attestation.require_trusted` | `false` | Whether a passkey whose statement reaches none of the trusted roots is refused; needs `trusted_roots` and a conveyance other than `none`. |
| `passkeys.attestation.allowed_aaguids` | `[]` | The AAGUIDs accepted, empty for any. |
| `passkeys.attestation.denied_aaguids` | `[]` | The AAGUIDs refused. |
| `passkeys.attestation.backup` | `allowed` | Whether a passkey that may be synced to other devices is `allowed`, `required` or `forbidden`. |
| `totp.issuer` | `null` | The issuer the authenticator application shows; the site name when null. |
| `totp.window` | `1` | The periods of 30 seconds accepted before and after the current one, 0 to 10. |
| `totp.lockout.threshold` | `10` | The wrong codes in a row on an account, whatever the session or the network, before the first wait. |
| `totp.lockout.base` | `60` | The seconds of the first wait, doubled at each further wrong code. |
| `totp.lockout.max` | `3600` | The longest wait, in seconds. |
| `sms.sender` | `null` | Service id of an `SmsSender`; a texter on the SMS transports of the Notifier component, without a bus, when null. |
| `sms.from` | `''` | The sender of the text messages, when the transport allows one. |
| `sms.message` | `Your code: {code}` | The text, `{code}` replaced by the code. |
| `sms.lifetime` | `600` | Seconds a code lasts. |
| `sms.attempts` | `5` | Tries a code allows. |
| `step_up.attribute` | `PHIL_STEP_UP` | The attribute the bundle's sensitive actions need: `PHIL_STEP_UP`, or `IS_AUTHENTICATED_RECENTLY` of Symfony Security. |
| `step_up.lifetime` | `300` | Seconds a proof grants `PHIL_STEP_UP`. |
| `sessions.touch_interval` | `300` | The fewest seconds between two writes of when a session was last seen. |
| `sessions.idle_timeout` | `7200` | Seconds without a request after which a session is closed: 0 for no bound, else at least 60 and longer than `sessions.touch_interval`. A refresh of an OpenID Connect token bound to the session counts as a request. |
| `sessions.max_age` | `43200` | Seconds after it opened past which a session is closed, however active: 0 for no bound, else at least 60. A refresh token bound to the session expires by then, and a refresh past it closes the session. |
| `external.link_verified_email` | `false` | Whether an identity whose provider verified an address links to the account that verified the same address, instead of asking the person to sign in first. |
| `external.register` | `true` | Whether an unknown external identity creates an account. |
| `oidc.issuer` | `null` | The https address clients know the provider by, without a trailing slash. |
| `oidc.algorithm` | `RS256` | The algorithm of new signing keys: `RS256`, `ES256` or `Ed25519` (`EdDSA`, the name RFC 9864 deprecates, is read as `Ed25519`). |
| `oidc.code_lifetime` | `60` | Seconds an authorization code lasts, at most 600. |
| `oidc.access_token_lifetime` | `600` | Seconds an access token lasts. |
| `oidc.id_token_lifetime` | `600` | Seconds an ID token lasts. |
| `oidc.refresh_token_lifetime` | `2592000` | Seconds a refresh token lasts. |
| `oidc.key_activation_delay` | `86400` | Seconds a new key is published before it signs. |
| `oidc.retired_key_retention` | `604800` | Seconds a retired key stays published. |
| `oidc.allow_localhost` | `false` | Whether redirect addresses on `localhost` over http are accepted, for development. |
| `oidc.lock_factory` | `lock.factory` | The `LockFactory` service that serializes the first signing key and each rotation; its store must be shared by every server. |
| `oidc.signing_keys.source` | `database` | Where the signing keys come from: `database`, made, sealed and rotated by the bundle; `file`, the files of `files`; `service`, the service of `service`. See [Keys and their rotation](oidc-provider.md#keys-and-their-rotation). |
| `oidc.signing_keys.automatic_rotation` | `true` | Whether `phil:identity-provider:rotate-keys` rotates the keys of the database when the schedule runs it; `false` leaves them until the command runs with `--force`. |
| `oidc.signing_keys.files` | `[]` | The key files of the source `file`, each a path or `{ path, kid }`: the first signs, the others are published. |
| `oidc.signing_keys.sealed` | `false` | Whether the key files are sealed under `secrets.kms_key`, by `phil:identity-provider:seal-key`. |
| `oidc.signing_keys.service` | `null` | The id of the service implementing `SigningKeySource`, for the source `service`. |
| `oidc.extra_scopes` | `[]` | Scopes besides `openid`, `profile`, `email`, `phone` and `offline_access` that clients may register, such as the scopes of a resource. |
| `oidc.client_authentication.methods` | all four | The methods clients may authenticate by: `client_secret_basic`, `client_secret_post`, `private_key_jwt`, `none`. See [Client authentication](oidc-provider.md#client-authentication). |
| `oidc.client_authentication.clock_skew` | `60` | Seconds a time of a client assertion may be off, 0 to 300. |
| `oidc.client_authentication.assertion_max_lifetime` | `300` | The furthest ahead, in seconds, the expiry of a client assertion may be, 1 to 3600; its `jti` is kept that long. |
| `oidc.client_authentication.legacy_assertion_audiences` | `false` | Whether a client assertion may also name the token endpoint at the issuer's origin, and its audiences in an array; off, its `aud` is the issuer, as a string (draft-ietf-oauth-rfc7523bis). |
| `oidc.actor_chain_limit` | `1` | The most actors a token names in its `act` claim (RFC 8693), each nested in the one it acts through, 1 to 5; a longer chain is refused. See [Who acts for whom](oidc-provider.md#who-acts-for-whom). |
| `oidc.token_exchange` | `false` | Whether a confidential client may exchange an access token it holds for another, by the token-exchange grant (RFC 8693). See [Token exchange](oidc-provider.md#token-exchange). |
| `oidc.require_nonce_without_pkce` | `true` | Whether an authorization request without a PKCE challenge, from a client registered with `--pkce-optional`, must carry a `nonce` (RFC 9700, section 2.1.1); `false` only for a test suite that plays such a client without one. |
| `oidc.refresh_token_bound_to_session` | `true` | Whether a refresh token issued in a session is refused once the session is closed, past `sessions.idle_timeout` or `sessions.max_age` — the refresh closing it then —, or older than `oidc.session_max_age`, its family revoked; a refresh counts as the activity of the session. |
| `oidc.session_max_age` | `null` | Seconds after a session opened past which its refresh tokens are no longer issued nor accepted; null for no bound but the end of the session. |
| `oidc.id_token.acr` | `null` | The `acr` of every ID token; null for none. |
| `oidc.id_token.idp` | `null` | The `idp` of every ID token; null for none. |
| `oidc.id_token.session_start` | `false` | Whether the ID token carries `session_start`, when its session opened. |
| `oidc.subject.type` | `account` | The `sub` of an account: `account` for its internal identifier, `public` for an opaque identifier the same for every client, `pairwise` for one per sector. See [Tokens](oidc-provider.md#tokens). |
| `oidc.subject.salt` | `null` | The secret, at least 32 bytes, that opaque and pairwise subjects are derived under; required by `public` and `pairwise`, and never changed once clients have seen subjects. |
| `oidc.backchannel_logout.enabled` | `false` | Whether the clients that registered a back-channel logout address receive a logout token when a session they have tokens of ends; needs `symfony/messenger` and `symfony/http-client`. See [Back-channel logout](oidc-provider.md#back-channel-logout). |
| `oidc.backchannel_logout.bus` | `messenger.default_bus` | The message bus of `SendLogoutToken`. |
| `oidc.backchannel_logout.http_client` | `http_client` | The HTTP client that posts the logout tokens. |
| `oidc.backchannel_logout.timeout` | `5` | Seconds a client has to answer, 1 to 30. |

## Rotating the secret

```yaml
phil_identity_provider:
    secret: '%env(IDENTITY_SECRET)%'
    previous_secrets: ['%env(IDENTITY_FORMER_SECRET)%']
```

Move the old secret to the head of `previous_secrets`. The links end by themselves, after the longer of
`links.verify_lifetime` and `links.reset_lifetime`; the recovery codes do not: the old secret stays until each person
has made new ones, or their codes stop working. **After a leak, do not keep the old secret**: whoever holds it could
sign a link that resets a password. Drop it at once and have the codes made again.

The counts of the sign-in and registration limits start again from zero. The login links and the "remember me" cookies
are signed by Symfony, under its own secret: these options change nothing there.

For `secrets.kms_key`, name the new key and keep the old one in `key_management`: each sealed value says which key opens
it. `oidc.subject.salt` never changes.

## A site that refuses some methods

A site that does not offer sign-in links nor text messages leaves `login_link` and `sms` off: their routes do not
exist, their controllers are not registered, and no page links to them.
