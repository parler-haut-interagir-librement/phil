# Upgrading

## From 0.1 to 0.2

**A ring of 24 keys or more no longer rotates.** `create()`, and `advance()` once a rotation is due, throw
`InvalidStep`: the last eight places are for compromises. Find the definitions whose rotations outrun their retirement
with `SecretDefinition::outrunsRetirement()`, then shorten the retirement window or lengthen the maximal age. The next
`retire()` or `advance()` takes out the previous keys the new window lets go, and the rotations start again.

A secret kept `forever()` has no such way out: after 23 rotations, it stays on its current key, and only a compromise
replaces it. Rotate it rarely, or on compromise only.

**`compromiseAll()`** tries every secret before it throws. To know which secrets still serve their leaked keys, call
`compromiseInventory()` or `compromiseEach()` and read each `Compromise`.
