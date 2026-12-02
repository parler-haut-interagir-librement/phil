# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Keep the measures and filters elsewhere | Implement `Contract\UserBlocksStoreInterface` and pass it to `UserBlocks`. |
| Undo a follow when a member blocks another, clear a cached feed | Listen to `Event\RestrictionAdded` on the PSR-14 dispatcher. |
| React to a measure lifted | Listen to `Event\RestrictionLifted`. |
| Read a filter from a form, an API request or an import | Pass the array to `FilterDefinition::fromArray()`. |
| Read the domain of a link | Pass the `Phil\Url\Url` to `Target::domainOf()`, or to `Content` as a domain. |
| Freeze time | Pass a PSR-20 clock. |

## Implementing the store

- A member holds one restriction per target at most: key the restrictions by owner, target kind and target value, and
  replace on `save()`. Index them by target too, for `between()` and `restrictionsOn()`.
- `restrictionsOn()` and `filtersFor()` are the two reads of a notification for many recipients: answer each with one
  query, the targets and owners bound as lists.
- Give back the restrictions and filters as they are stored, ended or not: the library reads the moment each one ends.
  `purgeExpired()` deletes those that ended at the moment given or before.
- A keyword filter keeps its definition as `FilterDefinition::toArray()` gives it, a JSON column for instance, and
  rebuilds it with `FilterDefinition::fromArray()`.
- `forget()` deletes the member's restrictions, the restrictions held on them as a member, and their filters.
