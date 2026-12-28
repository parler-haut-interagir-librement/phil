# Reference

Every public type of the package, with its role. The types under `Internal` are not part of the API.

| Type | Role |
|---|---|
| `ArchiveWriter` | Writes a package of `phil/content-transfer` as an archive. |
| `ArchiveExport` | The bytes of an archive, and the issues of its items. |
| `ArchiveReader` | Reads an archive without trust. |
| `ReadArchive` | The package an archive holds, and the issues found. |
| `BodySource` | Which copy the reader believes: `Document` or `EditedMarkdown`. |
| `Limits` | What an archive may hold. |
| `Issue`, `IssueCode` | What to tell about an item, and why; `blocks()` says whether it stays out. |
| `ContentModels`, `ContentModel` | How the items of each kind are read. |
| `FieldRule`, `FieldType` | What a field holds. |
| `ContentTree` | The items of a package under their parents. |
| `EditorialChanges` | What a reader sees change between two versions. |
| `FieldChange`, `ChangeKind` | One field that reads differently, with both values. |
| `ArchiveImporter` | Previews an archive on the target site, then imports it. |
| `ArchivePreview`, `PreviewLine` | What an import would do, a line per item. |
| `Outcome` | What becomes of an item. |
| `Matches` | The records of the target site chosen for items of the archive. |
| `Contract\CurrentContentsInterface`, `CurrentContent` | The contents of the target site as they are. |
| `Contract\MatchPolicyInterface` | What the person who imports may match. |
| `Markdown\MarkdownWriter`, `Markdown\MarkdownText` | A UJO document written as Markdown, and what it simplifies. |
| `Revision\Revision`, `Revision\RevisionHistory` | The saved versions of a content. |
| `Revision\Revisions` | Reads a history: groups, returns to the current text, review of one revision. |
| `Revision\RevisionGroup` | Saves that follow each other without an editorial change. |
| `Revision\RevisionMatch` | An older revision whose text is the current one again. |
| `Revision\RevisionRef`, `Revision\Review` | One revision a link points to, and what changed since. |
| `Revision\RevisionPurge` | Previews and carries out a purge of old drafts. |
| `Revision\PurgePlan`, `Revision\PurgeDecision`, `Revision\PurgeReason` | What a purge does with each revision, and why. |
| `Revision\Contract\RevisionStoreInterface` | Where the application keeps its revisions. |
| `Exception\ContentArchiveExceptionInterface` | Every exception of the package. |
| `Exception\InvalidArchive` | An archive that cannot be written, or is not one the library reads. |
| `Exception\InvalidConfiguration` | A value the application gives is not one the library takes. |
| `Exception\StalePurge` | The history changed since the preview of a purge. |
