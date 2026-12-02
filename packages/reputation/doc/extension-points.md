# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Choose the kinds, the cap, the floor and the threshold | Pass `ReputationRules`, built or read by `ReputationRules::fromArray()`. |
| Keep the ledger elsewhere | Implement `Contract\ReputationStoreInterface` and pass it to `Reputation`. |
| Evaluate trust after a change, cache a standing | Listen to `Event\ReputationChanged` on the PSR-14 dispatcher. |
| Warn a serial voter | Listen to `Event\SerialVotingDetected`. |
| Feed trust levels | Pass the standing to `ReputationMetric::into()`, as [Trust levels](trust-levels.md) shows. |
| Freeze time | Pass a PSR-20 clock. |

## Implementing the store

- `entriesOf()` gives the member's entries in the order they were first recorded — by their moment, then as they came
  —; `add()` replaces an entry with the same identifier where it stands, so that an annulled recognition keeps its
  place.
- An entry identifier is at most 64 characters; the other columns are those of `Entry`. Index the entries by member,
  and by peer, member and day for `recognitionsBetween()`.
- The points are read from every entry of the member. For members with long ledgers, cache the standing beside the
  ledger and drop it on `ReputationChanged`.
- Two recognitions of the same member at once may both pass the serial voting check: serialize them with a lock per
  member where that matters.
