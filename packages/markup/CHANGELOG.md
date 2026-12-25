# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/markup` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.6.0-alpha.

### Changed

- **Break.** A source whose document passes a limit of `phil/ujo` — 10,000 blocks, the length of a text, the tags in
  it — is refused by `InputTooComplex`, whose `$budget` is `document`, by the readers of Markdown, BBCode, the wikis,
  HTML and plain text. They let the `InvalidDocument` or the `InputTooComplex` of `phil/ujo` out, neither of them a
  `MarkupException`, so that a long text sent to a form ended in an error 500. The exception of `phil/ujo` is the
  previous one. A document refused for any other reason is a fault of the reader, and stays an `InvalidDocument`.
- Requires `phil/ujo` 0.4.0-alpha.
- The development requirements name `phil/bench`, which runs the benchmarks.

### Security

- `MarkdownReader` and `BBCodeReader` count the nodes a source is parsed into — blocks, items of lists, inline
  elements, tags — and refuse one that makes more than `maxNodes`, 32,768 by default, by `InputTooComplex`, whose
  `$budget` is `nodes`. Only table cells were counted: a source of 800 KB full of `[*]` was read within every ceiling
  and took 400 MB. The budget is the last argument of both readers and of `DefaultCompiler`;
  `MarkupReader::DEFAULT_MAX_NODES` is its default.

## 0.5.0-alpha - 2026-12-18

The readers of BBCode and of the wikis refuse a source whose variables expand to more
bytes than their ceiling, `maxBytes`, by `InputTooComplex`.

### Changed

- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.1.6 and 0.2.

### Security

- The readers of BBCode, MediaWiki, DokuWiki and Creole count the bytes each use of a variable writes, before it is
  copied, and refuse a source whose uses add up to more than their `maxBytes` by `InputTooComplex`, whose `$budget` is
  `expansion`. The ceiling bounded the source only: a value defined once and used tens of thousands of times grew a
  source of a megabyte into gigabytes. `Context::$maxExpandedBytes` holds the budget, `Context::expand()` counts it.
- A bare address of Markdown ended by closing parentheses never opened is trimmed of them in one pass. They were
  dropped one at a time, the parentheses of the whole address counted again each time: an address followed by a
  hundred thousand of them took seconds, in a time quadratic in their number.
- Requires `phil/svg-sanitizer` 0.2.0-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/ujo` 0.3.0-alpha, its latest security release; earlier versions are no longer accepted.

## 0.4.1-alpha - 2026-12-16

### Security

- Requires `symfony/html-sanitizer` 8.2.2: the security releases of Symfony of 2026-12-16 fix the advisories on the
  earlier versions, which are no longer accepted. The advisories fixed: `symfony/html-sanitizer` `CVE-2026-151736`
  (high), `CVE-2026-149645`, `CVE-2026-151727`, `CVE-2026-151731` and `CVE-2026-151732`.
- Requires `phil/email-address` 0.1.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.4.0-alpha - 2026-12-15

### Added

- `HtmlReader` resolves the relative addresses of a page — links, images, files, the sources, tracks and poster of a
  player, the address of a frame — against its base, by `phil/url`: its first `<base href>`, resolved against its
  canonical address when relative, or else its canonical address, `<link rel="canonical">`. An anchor stays one of the
  page, an address with a scheme stays as written, and a page without a base keeps its addresses as before. The
  package now requires `phil/url`.
- `Loss::$suggestion`: for an unknown anchor, the closest anchor the page names — the identifier most alike, its
  Levenshtein distance leaving a similarity of 0.7 at least, the first on a tie —, or `null`. `Context::lose()` takes
  it.

### Fixed

- `HtmlReader` no longer fails on an image or a drawing at the start or the end of a heading, a caption, a summary, a
  credit or a footnote, `<h2><svg>…</svg>x</h2>` with a store of extracted elements: the content was trimmed of NUL
  bytes too, which cut the mark of the image in half. It is trimmed of the white space of HTML alone. Found by the
  fuzz target `markup-html`.

### Changed

- Accepts `phil/ujo` 0.2, the minor version its main branch opens, as well as 0.1.2.
- Accepts `phil/url` 0.2, the minor version its main branch opens, as well as 0.1.6.

## 0.3.2-alpha - 2026-12-08

A row of a Markdown or HTML table keeps sixty-four cells, as in BBCode and the wikis, and no span of a table reaches
past the sixty-fourth column; a source whose tables hold more than 16,384 cells, read before, is refused by default. A
patch version and not a minor one: only a table of more than sixty-four columns reads differently, and only a source
of tables larger than a thousand rows of sixteen columns is refused.

### Added

- `EscapedHtmlTest`: raw HTML brought past the filter by an escaped `<` or by a code span, the shape of the bypasses
  fixed in league/commonmark 2.10.8 and 2.10.9, through the compiler then the purifier, at each level and in each
  format; none passes.
- `TableCeilingTest`, and linearity tests on tables full of pipes, escaped or not (the quadratic case comrak 1.0 to 1.2
  fixed, GHSA-7f8r-4rh5-vr5h), on a wide header over short rows and on rows of cells spanning rows.
- The seeds `table-pipes.md` and `escaped-html.md` of the fuzz target `markup-markdown`.
- `maxTableCells` on `MarkdownReader`, `BBCodeReader`, `MediaWikiReader`, `DokuWikiReader`, `CreoleReader`,
  `HtmlReader` and `DefaultCompiler`, which gives it to the readers it builds: the most cells the tables of a source
  hold together, the empty cells added to even out their rows included; `MarkupReader::DEFAULT_MAX_TABLE_CELLS`,
  16,384. A source with more is refused by `InputTooComplex`, whose `$budget` is `cells`.
- `InputTooComplex::cells()`, and the section [The budget of table cells](doc/analyser.md#the-budget-of-table-cells).
- `TableCellBudgetTest`; the fuzz targets of the readers with tables read under a budget of 256 cells and check that
  the tables of a source read never hold more (`tests/Fuzz/table-cells.php`), from the new seeds `table-cells`.

### Changed

- The development requirements ask for the latest minor of each dependency (`doctrine/orm` 3.8, `doctrine/dbal` 4.6).
- A row of a Markdown table keeps as many cells as its header, sixty-four at most, the text of the others joined to the
  last; so does a row of a table read by `HtmlReader`.
- A cell of a table spans no column past the sixty-fourth: one that starts at or past it spans one column, and one
  pushed past it by the cells above that span rows spans one row.
- `WikiLinearityTest` gives back the memory of each shape before the next: the tests of the package, run in one PHPUnit
  process, take 62 MB at most instead of 126 MB, under the 128 MB limit of PHP. Its readers have no budget of table
  cells, so that the time of a reading of 100 KB of cells is still measured.

### Security

- The empty cells added to even out the rows of a table grew with the product of its width by its number of rows: a
  Markdown header of a thousand cells over a thousand rows of one gave a million cells, 9 MB of HTML and 6 seconds from
  6 KB of source, and 12 KB exhausted 2 GB of memory. Cells spanning a hundred columns did the same in BBCode and the
  wikis, and rows of cells spanning rows, each pushing the next to the right, in BBCode, the wikis and HTML. A table is
  now 128 columns wide at most, and the time and memory grow with the source.
- A cell of a table took one to two kilobytes of memory once read, whatever the byte or two that wrote it, so that the
  memory of a reading still grew to hundreds of times the source: a megabyte of DokuWiki cells took about a gigabyte,
  and 125 KB of Markdown rows of one byte under a header of sixty-four cells, each made sixty-four cells long, 2 GB. The cells of the
  tables of a source, written or added, are now counted as they are made, against a budget of 16,384 by default, as
  cmark-gfm bounds the cells it adds (`MAX_AUTOCOMPLETED_CELLS`): a reading takes under 40 MB of cells in any format.
- BBCode kept every `[tr]`, `[td]` and `[th]` it lexed, some 400 bytes each, before the builder counted the cells:
  half a megabyte of `[tr][td]x` took 80 MB before it was refused, and as much of rows left empty, never refused,
  100 MB. The rows opened, the cells a row keeps and the cells it folds into its last are now each bounded by
  `maxTableCells` as the tags are lexed: the same source is refused in about 15 MB. A row of cells past the sixty-fourth
  joined each to the last as it came, in time growing with the square of their number (4,000 cells, half a second);
  they are now joined once. `BBCode::close()`, quadratic on a source of tags left open, is gone: the parser of the
  reader keeps the positions of the open tags of each name, and `BBCodeBench` reads a wide row too.
- An address between angle brackets in Markdown and DokuWiki, a DokuWiki link `[[…]]` and a BBCode `[email]` become a
  `mailto:` link when `phil/email-address` reads them, instead of PHP's `FILTER_VALIDATE_EMAIL`, as in the other PHIL
  packages: an address whose domain is in another script, `andre@exemple.québec`, becomes a link; a quoted part before
  the @ or an IP address for a domain no longer does, nor, in DokuWiki, an address with a space inside its angle
  brackets. Requires `phil/email-address` 0.1.

## 0.3.1-alpha - 2026-11-20

A Markdown source holding more than 100,000 lines, read before, is refused by
default. A patch version and not a minor one: a source of 1 MiB at most, the default ceiling, holds that many lines
only when most of them are empty.

### Added

- `Exception\InputTooComplex`, thrown by `MarkdownReader` for a source holding more lines than `maxLines`, counted
  before a list of its lines is built, whatever ends them; `$budget` names the budget, `lines`, and `$limit` its value.
- `maxLines` on `MarkdownReader`; `MarkdownReader::DEFAULT_MAX_LINES`, 100,000.
- The section [The budget of lines of Markdown](doc/analyser.md#the-budget-of-lines-of-markdown).
- Purifier corpus entries for character references padded with zeros and special schemes without their authority, and
  a test of images limited to some hosts in every address: `srcset` on `img` and `source`, a scheme without `//`, an
  address without its scheme, a host that only starts like an allowed one.

### Changed

- The fuzz target `markup-markdown` reads under a budget of 64 lines and checks that a source is refused exactly when
  it holds more; the seed `many-lines.md` mixes the three ends of a line.

## 0.3.0-alpha - 2026-11-18

A source longer than 1 MiB, or a UJO source longer than 4 MiB, read before, is
refused by default, so is an HTML longer than 4 MiB given to a purifier, and an HTML comment alone in Markdown is a
note instead of text.

### Added

- `Exception\InputTooLarge`, thrown by every reader and by `Adapter\DefaultCompiler` for a source longer than its
  ceiling, before a byte of it is read; `$bytes` and `$limit` say both lengths, and `check()` refuses an input above a
  ceiling.
- `maxBytes`, the ceiling of a source in bytes, on `MarkdownReader`, `BBCodeReader`, `MediaWikiReader`,
  `DokuWikiReader`, `CreoleReader`, `HtmlReader`, `TextReader`, `UjoReader` and `DefaultCompiler`, which gives it to
  the readers `reader()` returns and puts the reader of an add-on's format behind it; `MarkupReader::DEFAULT_MAX_BYTES`,
  1 MiB.
- `UjoReader::DEFAULT_MAX_BYTES`, the ceiling of a UJO source, that of `phil/ujo`'s `JsonDecoder`: 4 MiB.
  `ujoMaxBytes` on `DefaultCompiler`, the ceiling of a UJO source compiled or read, given to its reader of UJO and to
  the decoder behind it.
- `maxBytes`, the ceiling of an HTML purified in bytes, on `SanitizerPurifier` and its `defaultPolicies()`,
  `AmmoniaPurifier::defaultPolicies()` and `Purifiers::defaultPolicies()`: a longer HTML is refused whole by
  `InputTooLarge` before a sanitizer sees it; `HtmlPurifier::DEFAULT_MAX_BYTES`, 4 MiB. The fuzz target
  `markup-purifier` purifies under a ceiling of 2 KiB and checks that a longer input is refused.
- The Markdown reader keeps an HTML block of comments alone as the `note` tune of the block that follows it, or of the
  last block when none follows, as the HTML reader keeps the comments of a page: the speaker notes of a Marp deck are
  read as they are written.
- `testMarkdownIsReadInLinearTime()`, and the shapes of sibling HTML elements left out or whose `data-*` is not kept,
  in `WikiLinearityTest`; 100 KB of short Markdown paragraphs and of sibling HTML elements left out in
  `ReadersBench`; fuzz seeds of a Marp deck and of sibling losses.
- The section [The ceiling of a source](doc/analyser.md#the-ceiling-of-a-source), the section
  [The ceiling of an HTML purified](doc/reference.md#the-ceiling-of-an-html-purified) and the section
  [Comments](doc/markdown.md#comments) of the Markdown page.

### Changed

- Every reader, `DefaultCompiler` in every format — HTML and plain text included —, and so `Markup`, refuse a source
  longer than 1 MiB unless configured; a UJO source, longer than 4 MiB.
- `SanitizerPurifier`, `AmmoniaPurifier`, and so `Markup`, refuse an HTML longer than 4 MiB unless configured, where
  they purified any length before.
- An HTML comment alone in Markdown is no longer escaped as text below the level `all`, nor dropped at `all`: it is
  the note of a block.

### Fixed

- The Markdown reader appends each block in place: a document of many blocks, of many definition lists that follow
  each other, a list item holding many lists and a section of a stat block holding many blocks took a time that grew
  with the square of their number.
- The HTML reader counts the children of an element once for the paths of its losses: a page of many sibling elements
  left out took a time that grew with the square of their number.
- `ReadersBench` reads its sources written to be slow without the limits of a stored document, which their paragraphs
  of 100 KB broke.

## 0.2.1-alpha - 2026-11-15

### Added

- `Adapter\AmmoniaPurifier`: the policies of `SanitizerPurifier::defaultPolicies()` on the `ammonia` extension of PHP,
  for PHP 8.2 to 8.5, about twice as fast as the sanitizer from 12 KB and with a seventh of its memory on 100 KB; the
  same elements kept at each level, `style` and the addresses the extension does not check removed, classes filtered as
  `CodeClasses` filters them. A short HTML, an HTML of more than 10,000 tags, one holding `<noscript`, one that is not
  valid UTF-8, and images of limited hosts go to the sanitizer. `isAvailable()` tells whether the extension is loaded;
  `ext-ammonia` in `suggest`.
- `Adapter\Purifiers::defaultPolicies()`: `AmmoniaPurifier` where the extension is loaded, `SanitizerPurifier`
  otherwise, or always the sanitizer.
- `SanitizerPurifier::configurations()`, the configuration of each level the default policies are built from;
  `CodeClasses::keep()`, the classes kept of a `class` attribute.
- `Exception\MissingExtension`, thrown by an adapter whose extension is not loaded.
- `PurifierCorpusTest`, hostile HTML given to both purifiers at each level; the fuzz target `markup-purifier`; the
  benchmark `PurifierBench`, the purification alone; the worker page purifies with `Purifiers`.
- The page [Accelerators](doc/accelerators.md).
- `Adapter\CheckboxText`, the filter `DefaultCompiler` runs below the level `all`: the checkbox of a checklist item
  written as text, `☑` checked and `☐` not, so that the state is still read where no `input` is kept.
- `LossReason::MisplacedCheckbox`, a checkbox in a list item that is not at its start; `LossReason::PartialChecklist`,
  a checkbox at the start of an item in a list some items of which say no state; `LossReason::TableInListItem`, a
  table in a list item, which UJO has no place for.
- The section [Checklists](doc/reference.md#checklists) of the reference: what each level keeps of a checklist.

### Changed

- Bold and italic in Markdown — `**b**`, `__b__`, `*i*`, `_i_` — are `<strong>` and `<em>`, as CommonMark writes
  them, `***x***` being `<em><strong>x</strong></em>`; so are `'''bold'''` and `''italic''` in MediaWiki, and
  `**bold**` and `//italic//` in DokuWiki and Creole. BBCode's `[b]` and `[i]`, and the tags `<b>` and `<i>` of HTML,
  stay `<b>` and `<i>`.
- The level `all` keeps the checkbox of a checklist item: `SanitizerPurifier` writes each `input` again as
  `<input type="checkbox" disabled>`, `checked` when it had it, and removes an input of any other type or without a
  type. Below `all`, `label` is unwrapped, its text kept.
- `AmmoniaPurifier` gives an HTML that holds `<input` to the sanitizer.
- The HTML reader takes the state of a checklist item from the checkbox at its start only — a child of the `<li>`, or
  the first child of a `<label>` or a `<p>` it starts with —, and takes that checkbox out of the item's content.
- `phil/ujo` 0.1.2 or later is required, for the accessible checkboxes of its checklists.

## 0.2.0-alpha - 2026-11-14

### Fixed

- The HTML reader, and the HTML tags read in wikitext, keep `<strong>` and `<em>` as `<strong>` and `<em>` in UJO,
  instead of `<b>` and `<i>`.

### Changed

- The level `all` follows the safe elements of Symfony 8.2's HtmlSanitizer: `link`, `meta`, `plaintext`,
  `html`, `body` and the attribute `referrerpolicy` are no longer kept.
- `phil/ujo` 0.1.1 or later is required, so that `<strong>` and `<em>` are kept from the reader to the HTML rendered.

## 0.1.0-alpha - 2026-11-11

### Added

- `MarkupFormat` (`markdown`, `html`, `bbcode`, `mediawiki`, `dokuwiki`, `creole`, `text`, `ujo`), `nameOf()` the name of
  a case or of a format an add-on brings, and `Level` (`basic`, `forum`, `all`).
- `MarkedUpText`: a source, the name of its format and its purified HTML, a Doctrine embeddable; `doctrine/dbal` and
  `doctrine/orm` optional, in `suggest`, only an application that stores it needing them.
- `Exception\MarkupException`; `Exception\InvalidSource`, thrown for a UJO source that is not valid;
  `Exception\UnknownFormat`, for a format no reader knows and a name an add-on cannot take.
- `MarkupCompiler` and `HtmlPurifier`, the two ports, a format given as a `MarkupFormat` or by its name; `LevelAwareCompiler`, a compiler told the level its HTML will
  be purified at; `Markup`, which compiles — at the level, for a compiler that knows levels — then purifies.
- `Lexer\Cursor`, the analyser every reader shares: a cursor that lexes forward without regular expressions —
  `comesNext()`, `consume()`, `consumeWhile()`, `consumeUntil()`, `consumeThrough()` —, and moves back when a rule
  does not match; `Lexer\Slugger`, the unique anchors of a document's headings, in constant time per heading.
- `Reader\MarkupReader` and `Reader\Reading`: a source read into a checked UJO document of `phil/ujo`, with its
  metadata and its losses, `Reader\Loss` and `Reader\LossReason` — the element not kept, its path and why —; the
  readers given no normalizer share one, built once, that accepts `raw` blocks.
- `Contract\ExtractedElementStore`, the port where a reader stores, as files, the elements it extracts: an inline SVG drawing.
- `Reader\Markdown\MarkdownReader`, reading in two passes, blocks then inline content by one rule per
  token: CommonMark — headings, paragraphs, quotes, lists, code, rules, links and images, references, emphasis,
  escapes, entities, HTML —, the text of an image its alternative text and its title, written after its address or
  in its reference, its caption; the GitHub extensions — tables, strikethrough, autolinks, task lists —; footnotes;
  attributes `{.class #id}` and `{class,#id,property:value}` as tunes or a container; definition lists; heading
  anchors; `[TOC]`; `==highlight==`; ruby, `{漢字|かんじ}`; YAML front matter; `:::` blocks; raw HTML kept for `all`
  or escaped below; pages and columns, `{{ }}` blocks and the spans alone on their line mapped to the UJO types of the same role — boxed notes,
  read-aloud text, stat blocks, tables of contents, quotes, credits, class tables, spell lists, covers, page numbers,
  running footers, watermarks, banners, decorations. Any text is a document, read in linear time: emphasis is paired
  on a linked list of nodes and a paragraph of many lines is built in place. A `Reader\Markdown\Contract\MarkdownDialect`
  — `BaseDialect` to extend — adds its inline rules (`Rule\InlineRule`, `Rule\DelimiterRule('^')` for exponents) and
  block rules (`Contract\BlockRule`) after the built-in ones, turns off a built-in syntax (`MarkdownSyntax`), and reads
  its own metadata, `[label]: value` lines, definition marks and paragraph marks; what it keeps during one reading
  goes into `Context::$extra`.
- `Reader\BBCode\BBCodeReader`, on the same analyser, in linear time however the tags are nested,
  left open or closed without being opened: the tags of forums — bold, italic, underline, strikethrough, exponents,
  highlight, inline code, links, emails, images with their alternative text and their layout, quotes with their
  author, code with its language, lists ordered, counted or checked, tables with `colspan`, `rowspan` and `align`,
  headings, colors, alignment, spoilers, `[ruby=reading]` —
  and extensions in their style for every feature of the Markdown reader — `[footnote]`, `[dl]`, `[toc]`, attributes
  `id`, `class`, `align`, `width`, `height`, `wrap`, `[note]`, `[descriptive]`, `[warning]`, `[alert]`, `[wide]`,
  `[block]`, `[columns]` and `[column]`, `[pagebreak]`, `[columnbreak]`, `[statblock]`, `[credit]`, `[classtable]`,
  `[spacer]`, `[pagenumber]`, `[footer]`, `[watermark]`, `[banner]`, `[decoration]`, `[nbsp]`, `[icon]`, `[hspace]`,
  `[var]`, `[metadata]`, `[style]` —; raw HTML in `[html]` kept for `all` or escaped below.
- `Reader\MediaWiki\MediaWikiReader`, `Reader\DokuWiki\DokuWikiReader` and `Reader\Creole\CreoleReader`, built on one
  reader the three wikis share, `Reader\Wiki`, in linear time however marks, links, templates and
  containers are left open, crossed or nested: the native syntax of each wiki — headings, emphasis, links to pages and
  to other sites, images and files placed and sized, with their caption — and MediaWiki's `alt=` apart from it,
  Creole's text as the alternative text —, lists, task lists, definitions, indents, tables — MediaWiki's caption,
  spans and alignment, DokuWiki's `||` and `:::` spans and alignment by spaces —, preformatted text, text
  kept as written, line breaks, rules; MediaWiki's entities, magic words, comments and templates, DokuWiki's footnotes
  `((…))`, media placed by their spaces and macros `~~…~~`, Creole 1.0 and its additions — and extension tags they
  share, `<note>` in MediaWiki and DokuWiki and `<<note>>` in Creole, for every feature of the Markdown reader:
  footnotes, `<ref name>` referenced again, spoilers, colors, icons, spaces, variables, notes, read-aloud text,
  warnings, alerts and DokuWiki's note plugin, quotes with their author, toggles, blocks across the columns, classes
  of the look, columns side by side or flowing, stat blocks, credits, class tables, alignment, running footers,
  watermarks, banners, tables of contents, page and column breaks, page styles, spacers, page numbers, decorations,
  code with its language, metadata and style, attributes `id`, `class`, `align`, `width`, `height`, `wrap`; raw HTML
  in `<html>` kept for `all` or escaped below. `Reader\Wiki\WikiLinks` says where the pages and the media a wiki text
  names are found.
- `Reader\Html\HtmlReader`, HTML read into UJO through the HTML5 parser of PHP: paragraphs, headings, lists and
  checklists, quotes, figures, images — their `alt` the alternative text, their `<figcaption>` or else their `title`
  the caption —, code, rules, tables, definition lists, details, alignment and the inline elements UJO keeps; the HTML
  `phil/ujo` renders, its `ujo-*` classes and footnotes read back into their blocks; the styles a paste from a word
  processor writes read as bold, italic, underline and strikethrough; frames of known services as `embed` blocks,
  videos and sounds with their tracks, formulas in MathML, download links alone in their paragraph as attached files,
  abbreviations, languages as tunes and `<span lang>`, ruby, tables with their caption, spans, header cells and
  alignments, a cell's lists as lines with their marks, `data-*` attributes and comments as the `data` and `note`
  tunes, links of the schemes `phil/ujo` allows and anchors the page names, inline SVG drawings purified by
  `phil/svg-sanitizer` and stored by an `ExtractedElementStore`; scripts, styles and forms left out; what is not kept
  listed in the reading's losses; the title, the language and the named `<meta>` of a page as its metadata;
  `ext-dom` and `ext-libxml` required.
- `Reader\UjoReader`: UJO JSON read strictly by `phil/ujo`.
- `Reader\Text\TextReader`: plain text read into UJO, a paragraph for each run of lines, line breaks kept, every
  character escaped and the addresses made links.
- `Adapter\DefaultCompiler`: Markdown, BBCode, MediaWiki, DokuWiki, Creole and UJO read into UJO and rendered by
  `phil/ujo`; HTML as written; plain text by `Adapter\PlainText`, addresses made links by `Adapter\Autolink`;
  `reader()` gives the reader of every format into UJO, HTML's and plain text's included; the formats of add-ons, each
  a `Reader\Contract\ReaderProvider` given by name, read and rendered the same way; `formats()` the name of each.
- `Adapter\SanitizerPurifier`: a policy of `symfony/html-sanitizer` per level, taking the hosts images may come from,
  since an image of another site, which every reader's browser would call, is tracking at the `forum` and `all`
  levels; every class dropped but those of code, kept by `Adapter\CodeClasses`: `language-…` on `code` and `hl-…` on
  `span`; links of the schemes of `phil/ujo`, and MathML Core at `all`.
- The documentation in `doc/`, indexed by the README, with the correspondence of the features of every format.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
