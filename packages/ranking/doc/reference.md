# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Ranker` | Computes the key of an entry in a sort, sorts entries, explains a key, and gives the refresh horizon of a stored key. |
| `Entry` | The public signals of an entry: identifier, votes, publication, latest activity, community size. |
| `Sort` | The eight sorts, and whether each decays with time. |
| `Period` | How far back a list reaches, and the earliest publication it keeps. |
| `RankingPolicy` | The half-life, bump window, horizon, confidence and size of a call. |
| `Ranked` | An entry, its key and its position in a sorted list. |
| `Explanation` | The key of an entry in a sort and the named terms of its formula. |
| `Exception\RankingException` | Every exception of the package. |
| `Exception\InvalidInput` | A value never accepted. |
