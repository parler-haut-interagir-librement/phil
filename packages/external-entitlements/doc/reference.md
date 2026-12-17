# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Entitlement` | A feature a member of a source holds from a start until an end, or with no end; whether it holds at a moment. |
| `Membership` | What an adapter read about one supporter: status, levels and the end of the paid period. |
| `MembershipStatus` | Active, lapsed, cancelled, revoked, or none for a follower who never paid. |
| `FeatureMap` | The features each level of a source grants, and those of any paying supporter. |
| `Ledger` | Applies a membership, rereads a source, and says which features a member holds at a moment. |
| `Change` | An entitlement the ledger saved, with the one it replaced. |
| `ChangeKind` | Granted, extended, shortened or ended. |
| `Contract\EntitlementStore` | Where the entitlements are kept, one per source, member and feature. |
| `InMemoryEntitlementStore` | A store in memory, for tests and one-off scripts. |
| `Contract\EmailMembers` | The member id of the supporter who paid with an email address, matched to a confirmed address. |
| `HashedEmailMembers` | The member id of an address by default: `sha256:` and the SHA-256 of the address, trimmed and in lowercase. |
| `Patreon\PatreonMember` | Reads a member resource of Patreon's API v2 into a membership. |
| `Patreon\PatreonWebhook` | Checks the signature of a Patreon webhook and reads the membership it reports. |
| `Patreon\PatreonMembers` | Reads every member of a campaign from Patreon's API v2, page after page. |
| `Kofi\KofiPayment` | Reads a Ko-fi payment into a membership of one month; the member id of an address, the level of a tier name. |
| `Kofi\KofiWebhook` | Checks the verification token of a Ko-fi webhook and reads the payment it reports. |
| `GitHubSponsors\GitHubSponsorship` | Reads the payload of a GitHub `sponsorship` webhook into a membership. |
| `GitHubSponsors\GitHubSponsorsWebhook` | Checks the signature of a GitHub Sponsors webhook and reads the sponsorship it reports. |
| `GitHubSponsors\GitHubSponsors` | Reads every active sponsor of a user or an organization from GitHub's GraphQL API. |
| `OpenCollective\OpenCollectiveMembers` | Reads every active recurring contributor of a collective from Open Collective's GraphQL API v2. |
| `Exception\ExternalEntitlementsException` | Every exception the library throws. |
| `Exception\InvalidEntitlement` | An entitlement, a membership, a feature map or a setting that breaks a rule. |
| `Exception\InvalidPayload` | A platform document that is not what its API describes, with the place and the reason. |
| `Exception\RejectedWebhook` | A webhook whose signature does not match, or whose event is missing. |
| `Exception\SourceUnavailable` | A platform that could not be read to the end. |
