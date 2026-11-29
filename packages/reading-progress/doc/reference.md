# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Document` | A long text as blocks in reading order: positions, the percent read, the time left, finding a position again. |
| `Block` | One block of a document: its identifier, its text and its length in characters. |
| `Position` | Where a reader is: a block, an offset and a quote. |
| `Location` | A stored position found again, or lost, and how it was found. |
| `Anchoring` | Exact, moved, clamped or lost. |
| `Progress` | One reader's progress through one document: the last position, the furthest percent, the instants, and their stored text. |
| `ProgressUpdate` | The progress to store and the events of one recorded position. |
| `ReadingStarted` | The event of a reader's first position in a document, with identifiers only. |
| `ReadingCompleted` | The event of a reading complete, with identifiers only. |
| `Exception\ReadingProgressExceptionInterface` | Every exception of the package. |
| `Exception\InvalidDocument` | A document, a block or a reading speed outside its bounds. |
| `Exception\InvalidPosition` | A position outside its bounds, or a block the document does not hold. |
| `Exception\InvalidProgress` | A reader, a completion percent or stored progress the library refuses. |
