# Linking accounts

The package reads who signed in at Facebook; phil/identity-provider-bundle decides what to do with it.

## The sign-in

1. `/login/with/facebook` makes a state and a PKCE verifier of 256 bits each, keeps them in the session with the
   callback address, and sends the person to Facebook.
2. Facebook sends the person back to the callback. The package takes the attempt of the state, removed whatever comes
   of it, and refuses an answer that waited past `attempt_lifetime`, an error of Facebook and an answer without a
   code.
3. It exchanges the code at the token endpoint with the verifier and the client secret in its address, as Facebook
   documents it, then reads the profile with the access token.

No token is kept, and no refresh token is asked for. Every refusal is the bundle's `external.failed`; its cause is
logged at the `info` level, without a token or the person's data. Five sign-ins wait at once, one per tab: a sixth
drops the oldest.

## The identity handed over

| Field | From | Rule |
|---|---|---|
| `provider` | — | `facebook` |
| `subject` | `id` | Facebook's identifier of the user **for this application**, a number of up to 32 digits. Another application at Facebook gets another one: replacing the application detaches every account linked through it. Anything else is refused. |
| `email` | `email` | The address when it is one, at most 254 bytes; none otherwise. |
| `emailVerified` | — | Always false: Facebook does not say how it was verified. |
| `displayName` | `name` | Only with `profile: true`: control characters removed, trimmed, 200 characters at most. |

Since the address is never verified, the bundle never merges a Facebook account into an existing account on it,
whatever its `external.link_verified_email` says. A Facebook account whose address an account already has is refused:
the person signs in to that account and links Facebook from it.

## Linking and unlinking

A person signed in links Facebook from the bundle's page `/account/identities`. The same page unlinks it, after a
recent proof, and never removes the last way to sign in.

## Sources

The flow follows Facebook's own documentation, read on 2026-12-31:

- <https://developers.facebook.com/docs/facebook-login/guides/advanced/manual-flow>
- <https://developers.facebook.com/docs/facebook-login/guides/advanced/oidc-token>
- <https://developers.facebook.com/docs/graph-api/guides/secure-requests>
- <https://developers.facebook.com/docs/graph-api/reference/user>
