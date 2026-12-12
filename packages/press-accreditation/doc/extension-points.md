# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Store a desk | Keep `PressDeskJson::encode()` in a JSON column, beside the event id and the last day the purge reads |
| Ask the media | Build the form from the desk's `AccreditationPolicy`, and give its answer to `submit()` |
| Tell a person the decision | Read the last `Step` of their request: its status and its `Reason`, in the application's language |
| Print the badges | Render `badges()` with phil/paged-media or the application's templates |
| Open the press kit | Ask `hasAccess()` before phil/press-kit-bundle serves it |
| Purge after the event | Run `isDueForPurge()` on a schedule, with the application's clock, and store `purged()` |
| Give a person their data | Hand them `request()`; erase it with `withoutRequest()` |
