# Linking accounts

The package reads who signed in at Discord; phil/identity-provider-bundle decides what to do with it.

## The sign-in

1. `/login/with/discord` makes a state and a PKCE verifier of 256 bits each, keeps them in the session with the
   callback address, and sends the person to Discord.
2. Discord sends the person back to the callback. The package takes the attempt of the state, removed whatever comes
   of it, and refuses an answer that waited past `attempt_lifetime`, an answer whose `iss` is not Discord's (RFC 9207), an
   error of Discord and an answer without a code.
3. It exchanges the code at the token endpoint with the verifier and the client secret (HTTP Basic), then reads the
   profile with the access token.

No token is kept, and no refresh token is asked for. Every refusal is the bundle's `external.failed`; its cause is
logged at the `info` level, without a token or the person's data. Five sign-ins wait at once, one per tab: a sixth
drops the oldest.

## The identity handed over

| Field | From | Rule |
|---|---|---|
| `provider` | — | `discord` |
| `subject` | `id` | Discord's identifier of the user, a number of up to 20 digits, the same for every application. Anything else is refused. |
| `email` | `email` | The address when it is one, at most 254 bytes; none otherwise. |
| `emailVerified` | — | Always false: Discord is not the authority of that address, even when it says the person confirmed it. |
| `displayName` | `global_name`, or `username` without one | Only with `profile: true`: control characters removed, trimmed, 200 characters at most. |

Since the address is never verified, the bundle never merges a Discord account into an existing account on it,
whatever its `external.link_verified_email` says. A Discord account whose address an account already has is refused:
the person signs in to that account and links Discord from it.

## Linking and unlinking

A person signed in links Discord from the bundle's page `/account/identities`. The same page unlinks it, after a
recent proof, and never removes the last way to sign in.

## Sources

The flow follows Discord's own documentation, read on 2026-12-31:

- <https://docs.discord.com/developers/topics/oauth2>
- <https://docs.discord.com/developers/resources/user>
