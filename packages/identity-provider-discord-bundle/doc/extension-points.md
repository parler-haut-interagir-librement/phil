# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Call Discord through another transport | Set `http_client` to a Symfony HTTP client service; phil/safe-http still wraps it |
| Replace the two calls to Discord | Implement `Application\Contract\DiscordApi` and alias it |
| Decide how an identity is linked | Configure phil/identity-provider-bundle's module `external` |

## What stays closed

- The flow — the state, PKCE, one answer per attempt — has no option that weakens it.
- The address is never handed over as verified: an application that trusted it would let a Discord account take over
  an account it does not own.
- No token of Discord is kept.
