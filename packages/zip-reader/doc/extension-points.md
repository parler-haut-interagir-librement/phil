# Extension points

The package is at `0.x`: its API is stable only from its 1.0 release. Until then, a minor version may change it, and its
CHANGELOG says how.

| To | Do |
|---|---|
| Accept smaller or larger archives | Pass a `Limits` to `ZipReader` |
| Bound one file more tightly | Pass `maxBytes` to `read()` or `chunks()` |
| Check a path that a manifest names | Call `EntryPath::check()` or `isSafe()` |
| Say a refusal in the language of a person | Translate the `ArchiveProblem` |

No interface is there to be replaced: you give an archive, and the library gives its files.
