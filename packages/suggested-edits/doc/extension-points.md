# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Say who suggests and who reviews | Implement `Contract\SuggestionPolicyInterface`; there is no default. |
| Keep the suggestions elsewhere | Implement `Contract\SuggestionStoreInterface`, paging the waiting suggestions by identifier, and pass it to `SuggestedEdits`. |
| Compare by lines, paragraphs or HTML | Pass a `Tokenizer` of `phil/text-diff` to `submit()`; the review uses the suggestion's own. |
| Change the bounds | Pass `Limits` to `SuggestedEdits`. |
| Merge three texts without the service | Use `Merger` and `Review` directly. |
| Hear the changes | Pass a PSR-14 dispatcher to `SuggestedEdits`. |
| Freeze time | Pass a PSR-20 clock. |
