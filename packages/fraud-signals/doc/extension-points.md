# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Add a signal | Implement `Contract\SignalInterface`: a stable name of lowercase letters, digits, dots and hyphens, and `inspect()`, which gives a `Finding` or null. A finding never holds a fact of the submission, and its weight is 1 to 100. |
| Share the counters between servers | Implement `Contract\CounterStoreInterface` on Redis, a cache pool or a table, with an atomic increment and an expiry per key. It receives keyed digests only. |
| Try a signal without holding anyone | Name it in `Policy::of(observing: [...])`, or observe everything with `observe: true`. |
| Use a new list | Download it under its licence, keep its text, and read it with `IpRangeList::fromText()` or `DomainList::fromText()`. |
| Translate the reasons | Translate each `Finding::$reason` code with its `parameters`; the English `message` is for logs. |
| Decide with stored rules | Read the assessment — its score, decision and signal names — as facts of `phil/rules`, in the application. |
