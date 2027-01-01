# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Replace the two calls to Facebook, or their transport | Implement `Application\Contract\FacebookApi` and alias it |
| Decide how an identity is linked | Configure phil/identity-provider-bundle's module `external` |

## What stays closed

- The flow — the state, PKCE, one answer per attempt — has no option that weakens it.
- The address is never handed over as verified: an application that trusted it would let a Facebook account take over
  an account it does not own.
- The package calls Facebook with a client of its own, never the application's, which would log the secret in the
  addresses.
- No token of Facebook is kept.
