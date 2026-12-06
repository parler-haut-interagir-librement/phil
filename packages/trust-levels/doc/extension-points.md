# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Choose the levels and the privileges | Pass a `TrustLadder`, built or read by `TrustLadder::fromArray()`. |
| Keep the levels elsewhere | Implement `Contract\TrustStoreInterface` and pass it to `TrustLevels`. |
| Keep the pseudonyms elsewhere | Implement `Contract\PseudonymStoreInterface`, never replacing a record, and pass it to `Pseudonyms`. |
| Announce a change of level | Listen to `Event\TrustLevelChanged` on the PSR-14 dispatcher. |
| Journal the pseudonyms | Listen to `Event\PseudonymAssumed` and `Event\PseudonymUnmasked`. |
| Open pseudonyms by another privilege | Pass its name as the last argument of `Pseudonyms`. |
| Let trusted members hide a content | Install `phil/trust-levels-bundle` beside `phil/moderation-bundle`: it brings the adapter of `TrustedHiders`, as [Privileges](privileges.md) says. |
| Freeze time | Pass a PSR-20 clock. |
