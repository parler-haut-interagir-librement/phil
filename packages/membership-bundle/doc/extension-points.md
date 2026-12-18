# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Store the memberships elsewhere than with Doctrine | Implement `Phil\MembershipBundle\Domain\Contract\MembershipRepository`, and declare the services of the bundle with it |
| Act on a membership's life — a welcome message, a badge, a reminder | Listen to `MembershipGranted`, `MembershipExtended`, `MembershipCancelled` and `MembershipExpiring` |
| Grant memberships from another source — an order, an import | Call `Memberships::grant()` or `Memberships::extendFromSource()` with a `Source` of that kind |
| Open the features of an organization's subscriptions to its members | Set `organizations: true`; the bundle implements `OrganizationMembership` of phil/commerce-subscription-bundle |
| Answer access requests | Install phil/privacy-bundle; the bundle tags its exporter `phil_privacy.exporter` |
