# Linking accounts

The package reads who signed in at X; phil/identity-provider-bundle decides what to do with it.

## The sign-in

1. `/login/with/x` makes a state and a PKCE verifier of 256 bits each, keeps them in the session with the callback
   address, and sends the person to X.
2. X sends the person back to the callback. The package takes the attempt of the state, removed whatever comes of it,
   and refuses an answer that waited past `attempt_lifetime`, an error of X and an answer without a code.
3. It exchanges the code at the token endpoint with the verifier and the client secret (HTTP Basic), then reads the
   profile with the access token.

No token is kept, and no refresh token is asked for. Every refusal is the bundle's `external.failed`; its cause is
logged at the `info` level, without a token or the person's data. Five sign-ins wait at once, one per tab: a sixth
drops the oldest.

## The identity handed over

| Field | From | Rule |
|---|---|---|
| `provider` | — | `x` |
| `subject` | `id` | X's identifier of the user, a number of up to 20 digits, the same for every application. The handle, which its owner changes, is never read. Anything else is refused. |
| `email` | `confirmed_email` | The address when it is one, at most 254 bytes; none otherwise. |
| `emailVerified` | — | Always false: X is not the authority of that address, even though it names it `confirmed_email`. |
| `displayName` | `name` | Only with `profile: true`: control characters removed, trimmed, 200 characters at most. |

Since the address is never verified, the bundle never merges a X account into an existing account on it, whatever its
`external.link_verified_email` says. A X account whose address an account already has is refused: the person signs in
to that account and links X from it.

## Linking and unlinking

A person signed in links X from the bundle's page `/account/identities`. The same page unlinks it, after a recent
proof, and never removes the last way to sign in.

## Sources

The flow follows X's own documentation, read on 2026-12-31:

- <https://docs.x.com/fundamentals/authentication/oauth-2-0/authorization-code>
- <https://docs.x.com/fundamentals/authentication/oauth-2-0/user-access-token>
- <https://docs.x.com/x-api/users/user-lookup-me>
