# Reference

| Type | Kind | Role |
|---|---|---|
| `Phil\TextDiff\TextDiff` | `final readonly class` | The library in one object: texts and documents compared, texts merged, differences as HTML |
| `Phil\TextDiff\Tokenizer` | enum | How a text is cut into tokens: words, lines, paragraphs, HTML |
| `Phil\TextDiff\Diff` | `final readonly class` | The operations of a difference, both texts, the change list |
| `Phil\TextDiff\Operation` | `final readonly class` | A run of tokens kept, deleted or inserted |
| `Phil\TextDiff\OperationKind` | enum | Equal, delete or insert |
| `Phil\TextDiff\Change` | `final readonly class` | One change, its old and new text and its offsets |
| `Phil\TextDiff\ChangeKind` | enum | Insertion, deletion or replacement |
| `Phil\TextDiff\HtmlFormatter` | `final readonly class` | A difference as HTML with `<ins>` and `<del>` |
| `Phil\TextDiff\Merge` | `final readonly class` | A three-way merge: its chunks, its conflicts, its text |
| `Phil\TextDiff\MergeChunk` | `final readonly class` | One stretch of a merge: the base, each side, what it keeps |
| `Phil\TextDiff\MergeChunkKind` | enum | Unchanged, ours, theirs, both or conflict |
| `Phil\TextDiff\Merger` | `final readonly class`, internal | The diff3 merge of two token lists against their base |
| `Phil\TextDiff\Myers` | `final readonly class`, internal | Myers' algorithm over two lists of tokens, bounded |
| `Phil\TextDiff\Ujo\DocumentDiff` | `final readonly class` | Every block of two compared documents |
| `Phil\TextDiff\Ujo\BlockChange` | `final readonly class` | One block: what happened to it, where, and its field changes |
| `Phil\TextDiff\Ujo\BlockChangeKind` | enum | Unchanged, changed, added, removed or moved |
| `Phil\TextDiff\Ujo\FieldChange` | `final readonly class` | One value of a block that changed, by path |
| `Phil\TextDiff\Ujo\DocumentDiffer` | `final readonly class`, internal | Blocks paired by identifier, level by level, and compared value by value |
| `Phil\TextDiff\Ujo\DocumentFormatter` | `final readonly class`, internal | A document difference as HTML through `phil/ujo` |
| `Phil\TextDiff\Exception\TextDiffException` | interface | Every exception of the library |
| `Phil\TextDiff\Exception\InvalidText` | `final class` | A text that is not valid UTF-8 |
| `Phil\TextDiff\Exception\InvalidConfiguration` | `final class` | A negative bound of edits |
| `Phil\TextDiff\Exception\UnresolvedConflict` | `final class` | The text of a merge read while a conflict is left |
