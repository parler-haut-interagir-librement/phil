# Linking accounts

The package reads who signed in at Microsoft; phil/identity-provider-bundle decides what to do with it.

## The sign-in

1. `/login/with/microsoft` makes a state, a nonce and a PKCE verifier of 256 bits each, keeps them in the session with
   the callback address, and sends the person to Microsoft.
2. Microsoft sends the person back to the callback. The package takes the attempt of the state, removed whatever comes
   of it, and refuses an answer that waited past `attempt_lifetime`, an error of Microsoft and an answer without a
   code.
3. It exchanges the code at the token endpoint with the verifier and the client secret (HTTP Basic), then checks the
   ID token: its signature, a tenant the configuration accepts, the issuer of that very tenant, the issuer of the
   signing key, the audience, the times and the nonce.

No token is kept, and no refresh token is asked for. Every refusal is the bundle's `external.failed`; its cause is
logged at the `info` level, without a token or the person's data. Five sign-ins wait at once, one per tab: a sixth
drops the oldest.

## The identity handed over

| Field | From | Rule |
|---|---|---|
| `provider` | — | `microsoft` |
| `subject` | `tid`, `oid` | `tid` and `oid`, joined by a colon: the tenant and the object of the account in it, two lowercase GUIDs. The same person in two tenants is two identities, as Microsoft defines them. Anything else is refused. |
| `email` | `email` | The address when it is one, at most 254 bytes; none otherwise. |
| `emailVerified` | — | Always false: Microsoft documents that this claim may be wrong and changes over time, and the administrator of any tenant sets it as they like. |
| `displayName` | `name` | Only with `profile: true`: control characters removed, trimmed, 200 characters at most. |

Since the address is never verified, the bundle never merges a Microsoft account into an existing account on it,
whatever its `external.link_verified_email` says. A Microsoft account whose address an account already has is refused:
the person signs in to that account and links Microsoft from it.

## Linking and unlinking

A person signed in links Microsoft from the bundle's page `/account/identities`. The same page unlinks it, after a
recent proof, and never removes the last way to sign in.

## Sources

The flow follows Microsoft's own documentation, read on 2026-12-31:

- <https://learn.microsoft.com/en-us/entra/identity-platform/v2-oauth2-auth-code-flow>
- <https://learn.microsoft.com/en-us/entra/identity-platform/id-token-claims-reference>
- <https://learn.microsoft.com/en-us/entra/identity-platform/access-tokens>
