# Markdown

A Markdown file starts with the fields of the item in YAML, the body left out, under a key `archive` that says which item
it is. The text follows:

```markdown
---
archive:
  kind: page
  id: '42'
  url: 'https://site-a.example/rules'
title: 'The rules'
publishedAt: '2026-12-23T09:30:00-05:00'
---

Read the [edition \[revised\]](../../content/page/edition-3f0c1f5b8a7d2e64c1b09a7f5e3d2846.md) first.
```

Every character that Markdown would take for syntax is escaped, so that the text reads back as it was written, the
brackets of the title of a link included. A link to an item of the archive points to its file; any other keeps its
address.

## What is simplified

Markdown has no form for some of what a UJO document holds: columns, a gallery, a merged cell, an underlined word. The
Markdown file then holds the text, a link or an image, and an issue `simplified` names what it left out. The UJO document
of the archive loses nothing.

So is what `phil/markup` would not read back: a list or a block nested more than five deep, the tabs that indent the
lines of a code block, a note without a title that starts with a heading, a code with a bracket inside a link. A letter
that touches the mark of an emphasis may be written as an entity, `**Note.**&#84;ext`, or the mark would be read as an
asterisk.

`MarkdownWriter` can be used alone:

```php
use Phil\ContentArchive\Markdown\MarkdownWriter;
use Phil\Ujo\Ujo;

$markdown = new MarkdownWriter()->write(new Ujo()->decode($json));
$markdown->text;
$markdown->simplified; // ['gallery', 'inline.u']
```

## Reading an edited file

```php
use Phil\ContentArchive\ArchiveReader;
use Phil\ContentArchive\BodySource;

$archive = new ArchiveReader($models)->read($bytes, BodySource::EditedMarkdown);
```

A Markdown file that no longer matches its SHA-256 was edited, and its item is read from it, with an issue
`read-from-markdown`. Any other file must still match.

- The fields and the text are compared apart: when only the front matter was edited, the UJO document stays as it was.
- When the text was edited, it is read by `phil/markup`, and what the file had simplified is lost: the issue `simplified`
  names it, for a person to [decide before the import](import.md#formatting-lost).
- Only the first two lines of `---` bound the front matter. One further down is a separator of the text.
- A field removed from the front matter is removed from the item. A date may be written without quotes; the model of the
  kind judges it.
- A link to the file of an item becomes a link to the address of that item, found by its identifier in the manifest, and
  the item is added to the references. A link to a file the archive does not hold, or to an item without an address, gives
  an issue `unresolved-link` and stays as it is.
- Raw HTML is text, unless you give the reader a `MarkdownReader` built with `rawHtml: true` and a normalizer that
  accepts it.
- YAML aliases are refused, and a front matter holds 256 KiB and 20,000 values at most.

A person cannot add a content or a media file by adding it to the folder: the manifest names every file.
