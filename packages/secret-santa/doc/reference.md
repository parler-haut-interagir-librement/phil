# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Drawer` | Draws who gives to whom under rules and a policy, from a randomizer or a seed. |
| `Repairer` | Mends a draw after a withdrawal or a late arrival, and names the givers to tell. |
| `Constraints` | Who may not give to whom: forbidden pairs, groups kept apart, earlier gifts. |
| `CyclePolicy` | A single loop, a single loop when found, or any complete draw. |
| `Draw` | A complete draw: each participant's receiver and giver, its pairs and its loops. |
| `Pair` | One gift: a giver and a receiver. |
| `Repair` | A mended draw and the givers whose receiver changed. |
| `DrawSeed` | The secret seed of a verifiable draw, its commitment and its engine. |
| `JsonCodec` | Draws and rules to and from versioned JSON, every field checked. |
| `Exception\SecretSantaException` | Every exception of the package. |
| `Exception\InvalidInput` | A value never accepted. |
| `Exception\NoValidDraw` | No draw or no repair satisfies the rules. |
| `Exception\InvalidEncoding` | A stored draw or set of rules the codec refuses. |
