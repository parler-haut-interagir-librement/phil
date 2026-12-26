# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Keep the invitations elsewhere | Implement `Contract\InvitationStoreInterface`, keeping each change atomic, and pass it to `Invitations`. |
| Name the tables | Pass the names as the second and third arguments of `DbalInvitationStore`. |
| Change the limits | Pass an `InvitationPolicy`; a call to `invite()`, `share()` or `resend()` may ask its own validity. |
| Rotate the key | Pass the new key first to the `TokenHasher` of `phil/access-links`, the former ones after it. |
| Point the links elsewhere | Pass the `LinkFormat` of `phil/access-links` with the page and the parameter. |
| Freeze time or the draws | Pass a PSR-20 clock and a `Random\Randomizer`. |
| Apply what accepting gives | Read `AcceptedInvitation::grant()` and apply its role and groups when `isNew` is true, in the same transaction as `accept()`. |
