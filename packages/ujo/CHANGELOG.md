# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/ujo` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.4.0-alpha.

### Added

- `InvalidDocument::$limit`, the limit a document passes when it holds too much — blocks, levels, items, entries,
  characters —, null for any other refusal, and `InvalidDocument::exceeding()`: a reader tells a source that is too
  large from a fault of its own.

### Changed

- The development requirements name `phil/bench`, which runs the benchmarks.

## 0.3.0-alpha - 2026-12-18

### Added

- `Ujo::isBlank()` and `Normalizer::isBlank()`: whether a document shows nothing — no block, or only blocks blank by
  their type, nested ones included —, as a block editor leaves blank blocks out when it saves. A paragraph, a heading,
  an alert, a quote, a warning, a list, a code block and a table are blank when their texts show no character; a
  toggle when its text and its blocks are; columns when their blocks are; every other type never is.
- The `blank` hook of `BlockType`, for a type of your own, and `Html::isBlank()`.

### Security

- The inline sanitizer reads four more cases as a browser does (question 70). A tag the end of the fragment cuts,
  `a<b` or `<b title="x`, is dropped, where it was kept as text. A value is quoted only when a quote opens it:
  `title=a"b>` ends at its `>`, where a later quote made the tag take in the text that follows. A dropped element
  runs to the end tag that closes it and not to that of one it holds, so that
  `<template><template></template><b>x</b></template>` no longer lets `<b>x</b>` through; `<svg/>` and `<math/>`
  hold nothing. A NUL in the text of a formula becomes U+FFFD, outside its tokens `mi`, `mo`, `mn`, `ms` and
  `mtext`, and in that of `textarea` and `title`.
- An `InlineTool` that would keep an event handler, an attribute whose name starts with `on`, throws
  `InvalidConfiguration` when it is built: no allow list of an inline tool, written by hand or read from
  configuration, lets script through.

## 0.2.0-alpha - 2026-12-15

The inline sanitizer reads a fragment as the HTML5 tokenizer reads it, where it read some of it otherwise: what a
reader sees of a stored text is what a browser shows of what was written. Nothing it writes is less safe; the
differential trial against symfony/html-sanitizer keeps `InlineSanitizer`, without a dependency (question 109, F8).

### Fixed

- Character references are decoded as HTML5 decodes them: a legacy name without its semicolon (`&amp`, `&copy`, the
  `&not` of `&notin`), except in an attribute before a letter, a digit or `=`; a number without its semicolon;
  `&#0;`, a surrogate and a number past U+10FFFF as U+FFFD, a C1 control as the character windows-1252 puts there.
- A NUL between tags is dropped, as a browser ignores it, and read as U+FFFD in an attribute and in the text of an
  element whose content is text.
- The content of `xmp`, `plaintext`, `noembed` and `noframes` is text, up to the element's end tag or, for
  `plaintext`, to the end; it was read as tags. The content of `script`, `style`, `iframe`, `noscript`, `textarea` and
  `title` ends at their end tag even inside what looks like an attribute or a comment.
- The abrupt comments `<!-->` and `<!--->` end at once, and a comment ends at `--!>`; the bogus comments
  `<!doctype …>`, `<![CDATA[…]]>`, `<?…>` and `</ …>` are dropped, and `</>` ignored, where they were kept as text.
- A tag's name runs to a space, `/` or `>`: `<b<p>` is an element named `b<p`, unwrapped, and no longer a `<b>`.

### Added

- The fuzz target `ujo-inline-browser`: each profile's output, read by the HTML5 parser of PHP, holds only the
  elements, attributes and values the profile writes.
- `tests/Fuzz/differential/inline-symfony.php`, the differential trial of the inline sanitizer against
  symfony/html-sanitizer, run by hand; see [Against symfony/html-sanitizer](doc/testing.md#against-symfonyhtml-sanitizer).
- `ext-dom` and `symfony/html-sanitizer` in `require-dev`, for these two tests alone.

## 0.1.4-alpha - 2026-11-20

An inline HTML fragment that holds too many tags, or nests them too deep, is refused
as soon as its budget is spent. A patch version and not a minor one, as for 0.1.3-alpha: no field the normalizer
accepts, at most 100,000 characters, holds more tags than the default budget.

### Added

- `Exception\InputTooComplex`, thrown by `InlineSanitizer::sanitize()` and `toText()` for a fragment holding more tags
  and comments than `maxTokens`, and by `sanitize()` for one nesting its elements deeper than `maxDepth` — and so by the
  `Normalizer`, the `HtmlRenderer` and `PlainText` —; `$budget` names the budget, `tokens` or `depth`, and `$limit` its
  value.
- `maxTokens` and `maxDepth` on `InlineSanitizer`, kept by `withProfile()`; `InlineSanitizer::DEFAULT_MAX_TOKENS`,
  100,000, and `InlineSanitizer::DEFAULT_MAX_DEPTH`, 512.
- The section [The budgets of a fragment](doc/inline-html.md#the-budgets-of-a-fragment).

### Changed

- The inline sanitizer finds the tags of a fragment one at a time instead of all at once: it holds only the elements
  still open, and stops at the first tag past its budget.
- The benchmark reads hostile paragraphs within the default budgets: inline tags 512 deep, and 5,000 in a row.

## 0.1.3-alpha - 2026-11-18

An inline HTML fragment longer than 4 MiB, read before, is refused by default. A
patch version and not a minor one: only a document built in PHP can carry such a fragment, since `JsonDecoder` already
refuses a JSON document longer than 4 MiB.

### Added

- `Exception\InputTooLarge`, thrown by `InlineSanitizer::sanitize()` and `toText()` for a fragment longer than the
  sanitizer's ceiling, before it is read — and so by the `Normalizer`, the `HtmlRenderer` and `PlainText`, which read
  inline HTML through it —; `$bytes` and `$limit` say both lengths, and `check()` refuses an input above a ceiling.
- `maxBytes`, the ceiling of a fragment in bytes, on `InlineSanitizer`, kept by `withProfile()`;
  `InlineSanitizer::DEFAULT_MAX_BYTES`, 4 MiB, the ceiling of `JsonDecoder`.
- The second argument of `PlainText`, the `InlineSanitizer` it reads the text of HTML with, kept by `with()`.
- The fuzz target `ujo-inline`: the sanitizer on inputs nobody wrote, under a ceiling of 1 KiB.
- The section [The ceiling of a fragment](doc/inline-html.md#the-ceiling-of-a-fragment).

### Changed

- The inline sanitizer, and every path that reads inline HTML through it — a document built in PHP and converted to
  text or rendered without being decoded included —, refuses a fragment longer than 4 MiB unless configured.

## 0.1.2-alpha - 2026-11-15

### Changed

- A checklist item is rendered with a disabled checkbox, `checked` when the item is, in a `<label>` that holds the
  item's text: the state is announced by screen readers with the item's text as the checkbox's name, not only given
  to styles by `data-checked`. A nested list stays after the label.
- `Rendering::tag()` writes `input` without content or end tag.

## 0.1.1-alpha - 2026-11-14

### Fixed

- The `rich` profile keeps `<strong>` and `<em>` apart from `<b>` and `<i>`, instead of writing them as `<b>` and
  `<i>`: the strong importance and the stress emphasis keep their meaning for screen readers and search engines. Each
  pair is two tools sharing the name `bold` or `italic`, so a profile without `bold` leaves out both.

## 0.1.0-alpha - 2026-11-11

### Added

- `Document` and `Block`, immutable values of a UJO (Universal JSON Output) document: `fromArray()` checks the
  structure, `toArray()` writes the JSON form, `walk()`, `find()` and `children()` reach nested blocks.
- `JsonDecoder`, strict reading under a size and a depth limit, and `JsonEncoder`, writing with the empty objects of
  `data`, `tunes`, `meta`, `file` and `settings` kept as objects.
- `Schema`: `Shape`, `Property` and the fields `Html`, `Plain`, `Integer`, `Boolean`, `Choice`, `Link`, `ListOf`,
  `Blocks`, `Lazy`, `Dictionary` (named texts, bounded in number and length) and `TextOrShape` (a text or an object),
  each refusing a value with its path; `Property::filled()`, a value filled in for publication; `Sized`, the fields
  whose values have a size — the characters a reader sees, the items, the blocks, the entries —, and `Bounded`, a
  sized field within bounds for publication.
- `BlockType`, with its `fold`, `upgrade`, `check` and `publication` hooks and its `maxPerDocument`, the most blocks
  of the type one document may hold, and `BlockTypeRegistry`, by name or alias; the default registry built once and
  shared.
- `StandardTypes`: every official Editor.js tool — paragraph, header, list with nested items and checklists, quote,
  warning, delimiter, code, raw, table, image, link tool, attaches, embed and personality —, reading list 1.x, the
  checklist tool, the nested checklist, the simple image, alignment and anchors saved in the data, a code block's
  language, and an image's own alternative text, `alt`, apart from its caption; the rich form of a table — cells
  `{text, colspan, rowspan, header, align}`, a `caption`, the alignment of each column — beside its grid of texts,
  `TableGrid` laying its spans out as a browser does; an embed's `poster`, `title` and `qrCode` for paper.
- `EmbedServices`, the services an embed may frame and the hosts of their frames.
- `CommunityTypes`: alert, toggle, columns, math — in LaTeX, in MathML Core, or both —, mermaid, chart, button and
  gallery, folding the flat toggle and collapsible blocks, and reading the calumk columns, LaTeX, `AnyButton` and the
  carousel.
- `MediaTypes`: `video` and `audio`, their sources in order, their text tracks with their language, their poster and
  options, and their fallback for paper.
- `LayoutTypes`: page and column breaks, page styles, `wide`, column flows, spacers, page numbers, running footers,
  footnotes, tables of contents and lists of abbreviations generated at render, ten of each per document, indexes,
  watermarks, notes, read-aloud text, stat blocks, definition lists, credits, banners, decorations, QR codes and
  containers.
- `StoredMarkup`: the optional `rendered` property of `math`, `mermaid`, `chart` and `qrCode`, `{markup, key}`, the
  drawing written once on the server, at most 1 MiB, its key of 1 to 256 URL-safe characters.
- `TuneType`, `TuneRegistry` (the default one built once and shared) and `Tunes`: alignment, anchor, text variant,
  notice, indent, layout, mask, table of contents and variant, with the names of their Editor.js tunes; `language`
  (a BCP 47 tag and a direction), `data` (the `data-*` values of a block, rendered only when asked) and `note` (a
  writer's note, never rendered).
- `Normalizer`, checking a document into canonical form: types and tunes by canonical name, flat children folded,
  older forms upgraded, defaults written, HTML sanitized, identifiers unique, nesting limited, blocks limited in
  number — 10,000 by default — and HTML fields in length — 100,000 characters, 50,000 for the `raw` profile —; a
  document it returned is returned again as it is, not checked a second time unless asked at a level it was not
  checked at.
- `Validation`, the two levels a document is checked at: `Shape`, the default, for every save, a draft included, and
  `Publication`, for publishing, scheduling and review, which also asks the values the types require filled in and
  the bounds they set; the standard types require a heading, a quote, code and a person's name filled in, a list's
  items and a table's rows.
- `InlineSanitizer`, `InlineProfile`, `InlineTool`, `AttributeValue`, `LanguageTag` and `SafeUrl`: inline HTML
  sanitized in time linear in its length, however deep its elements are nested, with the `rich`,
  `plain`, `mathml` and `raw` profiles and every inline tool of Editor.js and of the community, abbreviations,
  passages in another language (`<span lang dir>`, `<bdi>` and `<bdo>` read as one), ruby and formulas in MathML Core
  included; a tool reads its patterns once and names its tags, `InlineTool::tags()`, by which a profile finds the
  tools of an element, may be kept only `within` other elements and may need `anyOf` its attributes; links of the
  web, `mailto`, `tel`, `sms`, `geo` and the messengers XMPP, Matrix and Viber, each scheme of its own form.
- `HtmlRenderer`, `Rendering` — with `remember()`, a value computed once per rendering, by which a table of contents and
  a list of abbreviations read the document once —, `BlockRenderer` and the default renderers `TextRenderer`,
  `CodeRenderer`, `ListRenderer`, `MediaRenderer` and `LayoutRenderer`: one renderer per type, replaceable, with the
  tunes written as identifiers, classes and styles, and every HTML value sanitized again; code blocks with their
  `language-…` class, coloured by a highlighter given to `withCodeHighlighter()` whose HTML is kept only when it is the
  escaped code in spans; an image's `alt` its own, or its caption's text without one; `StoredMarkupRenderer`, added by
  `withStoredMarkup()`, which writes a block's stored SVG or MathML once a closure has proved its key and falls back to
  the block's own renderer otherwise; `HtmlFilter`, last passes over the rendered HTML added by `withFilter()`; `lang`
  and `dir` from the `language` tune, and the `data` tune as `data-*` attributes once `withDataAttributes()` asks for
  them; videos, sounds and frames followed by their fallback for paper, `.ujo-print-fallback`.
- `PlainText`, one conversion to text per type, replaceable; an image gives its caption, or its `alt` without one;
  `passages()`, the text by language, as the `language` tunes of the blocks say.
- `Ujo`, the library in one object: `decode()` and `normalize()` at a validation level, `encode()`, `toHtml()` and
  `toText()`.
- `UjoException`, implemented by `InvalidJson`, `InvalidDocument`, `UnknownBlockType` and `InvalidConfiguration`.
- The documentation in `doc/`, one file per topic, indexed by the README, with the extension points.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
