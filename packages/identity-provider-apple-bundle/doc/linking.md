# Linking accounts

The package reads who Apple vouches for; phil/identity-provider-bundle decides what to do with it. This page says
what the package hands over, and how the bundle's rules then apply.

## The sign-in

1. `/login/with/apple` calls `AppleProvider::start()`: the package reads Apple's authorization endpoint from its
   discovery document, makes a state and a nonce of 256 bits each, keeps the attempt — the nonce, the callback
   address, when it started and the SHA-256 of the browser cookie — in the cache pool under the SHA-256 of the state,
   for `attempt_lifetime`, and sends the person to Apple with `response_mode=form_post`, the scopes, the state and the
   nonce. The answer sets the cookie `__Host-phil_idp_apple`: 256 random bits, `Secure`, `HttpOnly`, `SameSite=None`,
   for the lifetime of an attempt — the one the browser already holds when it is well formed, so that two tabs may sign
   in at once.
2. Apple posts the person back to `/login/with/apple/callback`, where the bundle's `ExternalAuthenticator` calls
   `AppleProvider::finish()`. The package takes the attempt of the state — removed from the pool whatever comes of
   it —, refuses an answer that waited past `attempt_lifetime`, that came with another cookie or none, an error of
   Apple's (`user_cancelled_authorize` among them), and an answer without a code.
3. The code is exchanged at Apple's token endpoint with a client secret signed for the occasion. No PKCE verifier is
   sent: Apple documents none for the web — its discovery document announces no `code_challenge_methods_supported`,
   and the parameters of its authorization endpoint hold no `code_challenge` (checked on 2026-12-05). The ID token's
   signature is checked against Apple's keys — `RS256` only, a `kid` Apple's set holds —, then its issuer
   `https://appleid.apple.com`, its audience, the Services ID, its `azp` when given, its times and its nonce.
4. The claims are mapped to the identity the bundle links (see below).

The access token, the refresh token and the ID token are read and dropped: nothing of them is kept. Every refusal is
the bundle's `external.failed`; its cause is logged at the `info` level, without a token or the person's data.

## Why a cookie of its own

Apple answers with a `POST` from `appleid.apple.com`. A browser does not send a cookie `SameSite=Lax` — the session
cookie's default — with a cross-site `POST`, so the attempt cannot wait in the session. It waits in the cache pool,
which anyone who knows the state could reach; the cookie, set by the application's own site before the person left,
binds the answer to the browser that started the sign-in, so that a state stolen from an address bar or a log is
useless elsewhere. The cookie holds random bits only, and the pool keeps their SHA-256.

## The identity handed over

| Field | From | Rule |
|---|---|---|
| `provider` | — | `apple` |
| `subject` | `sub` | Apple's stable identifier of the Apple ID for the team, printable ASCII of 1 to 255 bytes; anything else is refused. The address is never the key. |
| `email` | `email` of the ID token | The address when it is one, at most 254 bytes; none otherwise. The `email` of the `user` field, which nothing signs, is never read. |
| `emailVerified` | `email_verified`, `email` | True only when `email_verified` is true — the string `"true"` or a boolean — and Apple is the address's authority: a private relay address `@privaterelay.appleid.com`, or an `icloud.com`, `me.com` or `mac.com` one. |
| `displayName` | the `user` field | Only with the scope `name`, on the first sign-in, when Apple sends it: the first and last names, read once the ID token is checked, 4 KiB at most, control and format characters replaced by spaces, 200 characters at most. |

An Apple ID may carry an address of any domain, which Apple marks verified once the person proved they read its mail.
That proves less than an address Apple hands out itself, so the package hands such an address over as unverified, and
the bundle never links the Apple ID to an existing account by it.

### The private relay

A person may hide their address: Apple then hands out a private relay address, unique to the team, which forwards to
their own. It is the person's address for the application — verified, since Apple is its authority —, but it matches
no account made with their own address: the person signs in to that account and links Apple from it. Mail sent to
a relay address reaches the person only if the application's sending domains are registered with Apple, under
**Configure Sign in with Apple for Email Communication**.

### The name

Apple gives the name once, on the first sign-in of an Apple ID to the application, and never again: if that sign-in
fails — an error of the bundle, an account refused —, the name is lost. The bundle keeps it when it creates the account.

## The bundle's rules

`ExternalIdentities` of the bundle then decides, in order:

1. an Apple ID already linked signs its account in — and is refused when someone else is signed in;
2. someone signed in links the Apple ID to their own account;
3. an Apple ID whose address an account already has is refused with `external.email_known`: the person signs in to
   that account and links Apple from it. Accounts are merged on the address only when the bundle's
   `external.link_verified_email` is on, the package handed the address over as verified, and the account verified it
   too;
4. otherwise, with the bundle's `external.register`, an account without a password is created and linked, its address
   verified when the package handed it over as verified.

## Linking and unlinking

A person signed in links Apple from the bundle's page `/account/identities`, whose "Link with Apple" button starts the
same flow. Apple's answer is a cross-site `POST`, which the session cookie does not come with when it is
`SameSite=Lax`: the callback then sees nobody signed in, and the bundle signs in or links by the address, as its rules
say, instead of linking to the account of the person who clicked. To link an Apple ID to the signed-in account
whatever its address, the session cookie must come with Apple's `POST`:

```yaml
# config/packages/framework.yaml
framework:
    session:
        cookie_samesite: none
        cookie_secure: true
```

`SameSite=None` lets every cross-site request carry the session: the application's own CSRF protection must then hold
on its own, as the bundle's forms do with their tokens.

The same page unlinks an Apple ID, after a recent proof — never the last way to sign in of an account without a
password nor a passkey. Apple keeps the application among the person's apps until they stop using it in their Apple ID
settings, which sends `consent-revoked`; see [Notifications](notifications.md).
