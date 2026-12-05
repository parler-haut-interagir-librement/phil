# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Keep the protections elsewhere | Implement `Contract\ProtectionStoreInterface`, reading several subjects in one query, and pass it to both services. |
| Keep the journal elsewhere | Implement `Contract\JournalInterface`, for instance on an audit log, and pass it to `Protections`. |
| Let protections cascade | Implement `Contract\InclusionsInterface` on the application's inclusions and pass it to `ProtectionDecider`. |
| Define the levels | Build `Levels` from `Level::of()`, or from rules read by the `RuleReader` of `phil/rules`. |
| Add conditions to the levels | Pass a `ConditionTypes` registry holding them to `Level::of()`. |
| Read the application's facts | Pass them as the last argument of `decide()`, `protect()` and `lift()`. |
| Name who protects | Pass a level name as the last argument of `Protections`; the strictest otherwise. |
| Hear the changes | Pass a PSR-14 dispatcher to `Protections`. |
| Freeze time | Pass a PSR-20 clock. |
