# Exceptions

Every exception implements `Phil\TextDiff\Exception\TextDiffException`. The two thrown on a bad argument extend
`InvalidArgumentException`; the one thrown on a merge read too early extends `LogicException`.

| Exception | Thrown when |
|---|---|
| `InvalidText` | a text given to `compare()`, `words()`, `lines()`, `paragraphs()`, `html()` or `merge()` — or a text field of a document — is not valid UTF-8 |
| `InvalidConfiguration` | `TextDiff` is built with a negative bound of edits |
| `UnresolvedConflict` | `Merge::text()` is called while the merge has a conflict; `resolve()` settles them instead |

The messages name what is wrong:

```
The text cannot be compared: it is not valid UTF-8.
The number of edits searched for cannot be negative; got -1.
The merge has 2 conflict(s): resolve them, or read its chunks.
```

`documentToHtml()` lets through `Phil\Ujo\Exception\UnknownBlockType` from `phil/ujo` when the renderer has nothing
for a block's type. Comparing documents never throws on their structure: any two `Document` values can be compared.
