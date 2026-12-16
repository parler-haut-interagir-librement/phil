# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Keep the signal for the visit | Implement `AgeSignalStore`, over the session, with `AgeSignal::toArray()` and `fromArray()` |
| Cut the brackets at other ages | Pass your thresholds to `AgeBrackets`, every minimum age of your gates among them |
| Take a bracket from a platform or a proof | Build an `AgeSignal` with its `AssuranceMethod`, and pass it to `AgeDeclarations::accept()` |
| Word the brackets and the refusal | Write them in your own template and translations, from the keys of `AgeBracket` |
