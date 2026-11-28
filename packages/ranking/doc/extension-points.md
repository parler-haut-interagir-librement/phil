# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Tune the sorts — half-life, bump window, horizon, confidence, size of a call | Pass a `RankingPolicy` to `Ranker` |
| Sort in the database | Store the keys of `Ranker::key()`, as [stored keys](stored-keys.md) describes |
| Show members why an entry is where it is | Read `Ranker::explain()`, whose terms are named and stable |
| Offer a sort of your own | Compute its key in the application and sort beside the library's; the `Sort` enum is closed |

## What is stable

- The values of `Sort` and `Period`, fit for a query string or a stored setting.
- The names of the terms of `Explanation`, listed in the [sorts](sorts.md).
- The tie-breakers: the most recent publication, then the identifier compared as bytes.

## Exceptions

Every exception implements `Exception\RankingException`. The library throws only `Exception\InvalidInput`: an entry or
a policy out of its bounds, or more entries in one call than the policy allows.
