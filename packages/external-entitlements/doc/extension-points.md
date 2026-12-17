# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Keep the entitlements | Implement `Contract\EntitlementStore` over the application's database, one row per source, member and feature |
| Add a platform | Read its documents into `Membership::of()`, with the platform's key as source, and give the ledger its `FeatureMap` |
| Announce a change | Act on the `Change` values that `apply()` and `reconcile()` return: a welcome, a role given or taken back |
| Link a user | Keep the member id of each platform beside the user, for instance from a sign-in with Patreon or GitHub, or `KofiPayment::memberId()` of their confirmed address |
| Name a Ko-fi supporter | Implement `Contract\EmailMembers` over the accounts and their confirmed addresses, and give it to `KofiWebhook` |
| Reread on a schedule | Call `reconcile()` from a scheduled task with the `members()` of `PatreonMembers`, `GitHubSponsors` or `OpenCollectiveMembers`, and retry on `SourceUnavailable` |
