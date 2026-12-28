# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Give and receive the records of a site | Implement the ports of `phil/content-transfer`: `SourceSiteInterface`, `TargetSiteInterface` and `IdentityMapInterface`. |
| Show what an update changes, and leave alone what does not | Implement `Contract\CurrentContentsInterface` and pass it to `ArchiveImporter`. |
| Say which records the person who imports may match | Implement `Contract\MatchPolicyInterface` and pass it to `ArchiveImporter`. |
| Say what the fields of a kind hold | Pass `ContentModels` to the writer, the reader, the importer and `Revisions`. |
| Keep and purge revisions | Implement `Revision\Contract\RevisionStoreInterface` and pass it to `RevisionPurge`. |
| Accept your own types of blocks | Pass your `Ujo` to the writer, the reader and `EditorialChanges`, and a `PlainText` that knows them to `MarkdownWriter`. |
| Read an edited Markdown file differently | Pass a `MarkupReader` of `phil/markup` to `ArchiveReader`. |
| Bound an archive | Pass `Limits` to the writer and the reader. |

## Implementing the current contents

`current()` gives the fields as the site would export them, with its own addresses, and the records the content points to,
as `kind:identifier` of the target site. Give `null` for the references when you do not know them: the content is then
always updated, with its changes listed.

## Implementing the revision store

`remove()` removes every revision or none, in one transaction, and refuses one that became current, public or named since
the history was read: the check of the library comes before the transaction.
