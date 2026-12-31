# Archives

## The files

| File | What it holds |
|---|---|
| `manifest.json` | The format `phil-content-archive` and its version, the source site, the moment of the export, the roots, the items with their address, references and files, and the size and SHA-256 of every other file. |
| `index.md` | The contents under their parents, each linked to its Markdown file. For a person; the library never reads it. |
| `content/<kind>/<title>-<hash>.json` | The fields of an item, its UJO document included, exactly as the source site gave them. |
| `content/<kind>/<title>-<hash>.md` | The same content as [Markdown](markdown.md), for an item whose body is a UJO document. |
| `media/<name>-<hash>.<extension>` | A media file, once, whatever the number of items that hold it. |

The hash is made from the kind and identifier of the item, or from the bytes of the media file. On one
server, the same package gives the same archive; elsewhere, the time zone and the version of zlib may change its bytes,
not its files.

`ArchiveWriter::write()` gives the bytes and a list of issues: the items their model refuses, which are written all the
same, and what each Markdown file simplifies.

## Models

A `ContentModel` says how the items of a kind are read:

```php
use Phil\ContentArchive\ContentModel;
use Phil\ContentArchive\ContentModels;
use Phil\ContentArchive\FieldRule;
use Phil\ContentArchive\FieldType;

$models = new ContentModels(
    new ContentModel(
        'page',
        title: 'title',
        body: 'body',
        parent: 'parent',
        rules: [
            new FieldRule('title', required: true, maxLength: 200),
            new FieldRule('publishedAt', FieldType::DateTime),
            new FieldRule('status', choices: ['draft', 'published']),
            new FieldRule('tags', FieldType::TextList),
        ],
        bookkeeping: ['views', 'savedAt', 'savedBy'],
    ),
    new ContentModel('author', title: 'name', body: null),
);
```

- The body is a UJO document, as an array or as its JSON. Give `null` to a kind whose text is not UJO, or each of its
  items is in error.
- The parent is a field that holds the key of an item, `page:41`, or the identifier of an item of the same kind. An item
  that is its own ancestor is in error.
- A bookkeeping field travels with the item, but is never an editorial change.
- `closed: true` refuses a field the model does not name.

A kind without a model has its title in `title`, its document in `body` if it has that field, and any other field.

| Type | What it accepts |
|---|---|
| `Text`, `Integer`, `Number`, `Boolean` | A value of that type; nothing is converted. |
| `Date` | A day that exists, `2026-12-23`. |
| `DateTime` | An instant with its offset, `2026-12-23T09:30:00-05:00`. |
| `TextList` | A list of texts. |
| `Any` | Any value. |

## Before an archive leaves the site

An archive holds every field the source site gave, in the JSON and in the front matter of the Markdown: an internal
note, the address of a reviewer. `unlistedFields()` gives those that no model names, before anything is written:

```php
use Phil\ContentArchive\ArchiveWriter;

$writer = new ArchiveWriter($models);

foreach ($writer->unlistedFields($package) as $issue) {
    // $issue->ref is the item, $issue->detail the name of the field; its value is never quoted.
}
```

Leave a field out in your `SourceSiteInterface`, never by editing the Markdown: the JSON of the archive would still hold
it. Name in the model, as a rule or as bookkeeping, a field that may travel. A kind without a model names its title and
its body only.

## Reading without trust

`ArchiveReader::read()` checks the archive in this order, and throws `InvalidArchive` at the first fault:

1. the limits, from the directory of the ZIP file, before anything is uncompressed, and the JSON values before they are
   decoded;
2. the manifest, its format and its version;
3. every file against its size and SHA-256: none missing, none added, none altered;
4. the parts of the package, as `phil/content-transfer` checks them.

An item its model refuses does not refuse the archive: it gives an `Issue`, and the import leaves it out. Files that a
system adds when a person zips a folder, such as `.DS_Store`, are left out, and one folder around everything is looked
through.

| Limit | Default |
|---|---|
| `archiveBytes`, the ZIP file | 256 MiB |
| `entries`, its files | 25,000 |
| `entryBytes`, one file uncompressed | 64 MiB |
| `totalBytes`, every file uncompressed | 256 MiB |
| `jsonValues`, the JSON values of the whole archive, manifest included | 1,000,000 |

An archive holds 10,000 items at most, each named once. Several items may share one media file.

The whole archive is held in memory while it is written or read: lower the limits for a small server.
The JSON takes about 200 bytes of memory for each value, and up to 400 in an archive someone forged: raise `jsonValues`
with `memory_limit`.

The sums find an accident, not a forger, who would write the manifest again. Let only members you trust import an
archive, and check the bytes of each media file before you serve it: its media type is the word of the source site.
