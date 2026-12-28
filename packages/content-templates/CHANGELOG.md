# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/content-templates` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.1-alpha.

### Fixed

- A template moved to another container or another purpose is no longer the default of the one it left, even if it comes
  back.

## 0.1.0-alpha - 2026-12-18

### Added

- `Template::of()`: a template by purpose (`Content`, `SupportReply`, `ModerationReply`) and scope (global or one
  container), with 1 to 32 bodies by locale and a fallback to the language, then to the body of every locale, then to
  the first; up to 64 fields, 20 guiding questions never written, and the variables it may name; checked whole when
  built, `InvalidSyntax` naming the line.
- `Field::text()` and `Field::rows()`: a label, a prompt never written, required or not; rows of 1 to 16 text columns.
- The closed syntax: `{{ name }}`, `{{#if}}`, `{{#unless}}`, `{{#each}}`, `{{else}}`, `{{ "text" }}`; a block tag alone
  on its line takes the line with it; 64 KiB, 1 000 tags and 8 levels of blocks at most.
- `Variables`, with `today` and `now` from the clock in the timezone of the `Context`, and `author.name` and
  `parent.title`; a template names only declared paths, and a column never falls back to the value around it.
- `TemplateRenderer`: values escaped for `Format::Markdown`, `Html` or `Text`; 10 000 characters per value, 500 rows and
  1 MiB of text at most; every blank required field named at once by `MissingFields`.
- In Markdown, the bare addresses GFM links — `www.`, `http://`, `https://`, `ftp://` and email addresses — neutralized
  by an escape that is not written.
- `Format::Ujo`: a body that is a UJO document, its texts filled and escaped as HTML, a block kept by a `template` tune
  `{"if": …}` or `{"unless": …}`, or repeated by `{"each": …}` for each row with its copies named `<id>-<row>`; 8 levels,
  10 000 blocks and 1 MiB at most; `InvalidSyntax::$why` names the block.
- `TemplateRenderer::preview()`: a template filled with the labels of its fields and the paths of its variables, for a
  person who picks one.
- `TemplateLibrary`: the templates of the container then the global ones, by label; a default per container then a
  global one; a template of another purpose or container refused with `UnknownTemplate`; `use()` gives a copy,
  `RenderedContent`, without link to the template.
- `Insertion` (`Before`, `After`, `Replace`), and `MarkdownSections` with its `SectionPreview`: the subheadings a
  replacement touches and the heading where it stops, fenced code blocks left out.
- `Contract\TemplateStoreInterface` and `InMemoryTemplateStore`.
- `Exception\ContentTemplatesExceptionInterface`, `InvalidTemplate`, `InvalidSyntax`, `InvalidFill`, `MissingFields`,
  `UnknownTemplate` and `UnknownSection`.
- The fuzz targets `template-body`, `ujo-body` and `markdown-sections`.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
