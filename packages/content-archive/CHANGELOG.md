# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/content-archive` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.0-alpha.

### Added

- `ArchiveWriter::unlistedFields()` and `IssueCode::UnlistedField`: the fields the models do not name, told before the
  archive is written, so that an internal note does not leave the site unnoticed. `write()` keeps every field, as before.

### Changed

- The development requirements take `phil/share-links` 0.2, its security release, and no earlier version.
- Refuses `phil/share-links` before 0.2, its latest security release, when installed.

## 0.1.0-alpha - 2026-12-29

### Added

- `ArchiveWriter` and `ArchiveReader`: a ZIP archive with a manifest, the fields and UJO document of each item, the same
  content as Markdown with a YAML front matter, media files and an index, read within limits and checked file by file.
- `BodySource::EditedMarkdown`: the contents whose Markdown file a person edited are read from it, the others from their
  UJO document.
- `MarkdownWriter`: a UJO document as Markdown, its literal characters escaped, with the list of what is simplified.
- `ContentModels`: the title, body, parent, metadata and bookkeeping fields of each kind.
- `ArchiveImporter`: a preview item by item, with the changes a reader sees, and `Matches` for the authors and the items
  the archive does not hold.
- `Contract\MatchPolicyInterface`: the application says what the person who imports may match, at the preview and again
  at the import.
- `ArchivePreview::losingFormatting()`: the contents an import would write without a part of their formatting, for a page
  to ask for a confirmation.
- An item in error holds back the items under it, at any depth: `Outcome::Held`, and `PreviewLine::$heldBy` names the item
  to correct.
- `Revisions`: identical saves grouped, a text brought back recognized, and the review of one revision by a link.
- `RevisionPurge`: old drafts removed after a preview, the landmarks kept, and only a text counted in the quota.
- The documentation in `doc/`, with its French mirror.

### Security

- The manifest is refused beyond 10,000 items or when it names an item or a file of data twice, before any file is hashed.
- Writing a field made of thousands of small inline elements takes a time in proportion to its length.
- An archive is refused when its JSON holds more values than `Limits::$jsonValues`, before it is decoded.
- A matched page is remembered once the site has accepted its update, no longer before.
