# The analyser

The readers are written on one analyser, in the manner of a hand-written lexer: a cursor that moves forward through
the text and rules that lex one kind of token each, without regular expressions where a cursor can do the work.

## The cursor

`Lexer\Cursor` reads a text byte by byte; the characters of every syntax are ASCII, and a character of several bytes
is consumed whole by the methods that consume runs.

| Method | What it does |
|---|---|
| `current()`, `peek($offset)` | The byte at the position, or at an offset — negative to look back — `''` outside the text |
| `comesNext($text)` | Whether the text at the position starts with this one |
| `consume($text)` | Moves past the text when it comes next |
| `consumeWhile($characters)`, `consumeUntil($characters)` | The run of bytes among, or not among, the characters, consumed |
| `consumeThrough($delimiter)` | The text up to a delimiter, consumed with it; `null`, and nothing consumed, when it never comes |
| `advance($length)`, `rest()` | Bytes, or all that is left, consumed |
| `position()`, `moveTo($position)` | Where the cursor is; how a rule that does not match gives the text back |

`Lexer\Slugger` makes the anchors of one document, unique, as GitHub writes them; it remembers the suffix each text
reached, so that many headings of the same text take constant time each.

## Two passes

Markdown is read in two passes, so that a link reference, a footnote or a variable may be defined after the text that
uses it.

1. **Blocks.** `BlockParser` reads the lines. A container gathers its lines — those of a quote without their `>`,
   those of a list item without their indentation, those between `{{` and `}}` — and reads them as a document of its
   own. Each block is a UJO block whose inline content is not read yet: an `Inline` of Markdown pieces.
2. **Inline content.** `Resolver` reads every `Inline` with `InlineParser`, splits paragraphs around their images,
   gives headings their anchors, and adds the footnotes referenced at the end.

`InlineParser` lexes with one rule per kind of token, each started by its own characters; the text between tokens is
escaped. The delimiter runs of emphasis are kept as tokens, then paired as CommonMark pairs them: from the first
closer, with the nearest opener of the same character.

| Rule | Starts with | Lexes |
|---|---|---|
| `EscapeRule` | `\` | an escaped punctuation character, a line break |
| `EntityRule` | `&` | an HTML entity |
| `CodeSpanRule` | `` ` `` | a code span |
| `AngleRule` | `<` | an autolink, or raw HTML |
| `LinkRule` | `[`, `!` | a link, an image, a footnote reference |
| `BareLinkRule` | `h`, `w` | an address without brackets |
| `DelimiterRule` | `*`, `_`, `~`, `=`; `^` for a dialect that adds it | a delimiter run, and whether it opens or closes |

The rules of a `MarkdownDialect` come after these, on their own characters: see
[Extension points](extension-points.md#dialects-of-markdown).

BBCode is read in two passes too. `Reader\BBCode\Parser` lexes the tags with the cursor into a tree, closing what
is left open; `Builder` makes the tree into UJO blocks whose inline content is HTML already, and the `Resolver` of
the Markdown reader splits paragraphs around images, gives headings their anchors and adds the footnotes. The boxes,
stat blocks and page styles are those of the Markdown reader, made by its `Curly`. See [BBCode](bbcode.md).

The wikis share one reader, `Reader\Wiki`, each wiki giving it its syntax. `Containers` sets the tags of containers
on lines of their own in one pass; `Engine` reads the lines into blocks — the containers and the tags of pages it
knows, the other blocks asked of the wiki's syntax, paragraphs —; `Spans` reads inline text with the cursor, the
characters of the wiki lexed by its syntax, the marks of emphasis paired as they come. The `Resolver` of the Markdown
reader then places images, gives headings their anchors and adds the footnotes. See [The wikis](wikis.md). The HTML
reader walks the tree the HTML5 parser of PHP builds; see [HTML](html.md).

## Limits

A text from anyone is read in time linear in its length. Containers nest five deep, brackets of a link 32 deep,
parentheses of an address 32 deep and `{{ }}` spans 8 deep; deeper, the markers are text. As in CommonMark, a
search for an opener that failed is not made again below the closer it failed for. The second pass replaces image
marks by splitting the HTML once, and adds the footnotes in one pass over them. BBCode tags nest 32 deep; its limits
are in [BBCode](bbcode.md).

The blocks of a document are appended in place, so that a text of many paragraphs, headings, definition lists or
lists takes a time that grows with their number; the definition lists that follow each other are joined in one pass.
The HTML reader counts the children of an element once, the first time the path of one of them is written in a loss,
so that the losses of many siblings take a time that grows with their number too.

A row of a table keeps sixty-four cells in every format, the text of the others joined to the last, and no span
reaches past the sixty-fourth column: a cell that starts at or past it spans one column, and one pushed past it by the
cells above that span rows spans one row. A table is then 128 columns wide at most, so that the empty cells added to
even out its rows grow with their number. Before, a Markdown header of a thousand cells over a thousand rows of one
gave a million cells, 9 MB of HTML from 6 KB of source. The cells of a Markdown row are split in one pass, escaped
pipes included. The cells of all the tables of a source are held to a budget: see
[The budget of table cells](#the-budget-of-table-cells).

## The ceiling of a source

Each reader, and `Adapter\DefaultCompiler`, refuses a source longer than its ceiling before it reads it: it throws
`Exception\InputTooLarge`, which says the length of the source and the ceiling in `$bytes` and `$limit`, and never cuts
the source to fit. The ceiling is counted in bytes, a character of UTF-8 counting each of its bytes. It is the
`maxBytes` argument of each constructor, `MarkupReader::DEFAULT_MAX_BYTES` — 1 MiB — by default, but for UJO:
`UjoReader::DEFAULT_MAX_BYTES` is the ceiling of the decoder of `phil/ujo`, 4 MiB, since the JSON of a document weighs
more than the text it holds.

```php
$reader = new MarkdownReader(maxBytes: 262_144);                             // 256 KiB
$compiler = new DefaultCompiler(maxBytes: 2 * 1_048_576);                   // 2 MiB, in every format but UJO
$compiler = new DefaultCompiler(maxBytes: 262_144, ujoMaxBytes: 1_048_576); // 256 KiB, and 1 MiB for UJO
```

`DefaultCompiler` checks the source before it compiles it, in every format — HTML and plain text, which it compiles
without a reader, included —, gives its ceiling to the readers `reader()` returns, and puts the reader of an add-on's
format behind it. A UJO source has a ceiling of its own, `ujoMaxBytes`, which the compiler gives its reader of UJO and
the decoder of `phil/ujo` behind it, so that both refuse at the same length. `Markup` refuses what its compiler refuses.

## The budget of lines of Markdown

A source that fits in its ceiling can still be made of little else than line breaks: a megabyte of them is a million
lines, each one an entry of the lists the Markdown reader builds. `MarkdownReader` counts the lines of a source before
it builds them — `\r\n`, `\r` and `\n` each end one — and refuses a source holding more than its budget by
`Exception\InputTooComplex`, whose `$budget` is `lines` and `$limit` the budget, without cutting the source to fit.
The budget is the `maxLines` argument of its constructor, `MarkdownReader::DEFAULT_MAX_LINES` — 100,000 — by default:
a megabyte of prose holds a few tens of thousands of lines. The readers `DefaultCompiler` builds keep the default.

```php
$reader = new MarkdownReader(maxBytes: 4 * 1_048_576, maxLines: 400_000); // 4 MiB, 400,000 lines
```

## The budget of table cells

A cell takes one to two kilobytes of memory once read, whatever the byte or two that wrote it: a pipe in Markdown or
DokuWiki, `||` in MediaWiki. A megabyte full of cells, or of rows of one byte under a header of sixty-four cells,
each made sixty-four cells long, took hundreds of megabytes, and 125 KB of Markdown took 2 GB. The readers of
Markdown, BBCode, MediaWiki, DokuWiki, Creole and HTML count the cells of the tables of a source as they make them —
the cells written, sixty-four at most in a row, and the empty ones added to even out the rows, as cmark-gfm counts
the cells it adds — and refuse the source whole by `Exception\InputTooComplex`, whose `$budget` is `cells` and
`$limit` the budget, once all its tables together hold more. The budget is the `maxTableCells` argument of each
constructor, and of `DefaultCompiler`, which gives it to the readers it builds: `MarkupReader::DEFAULT_MAX_TABLE_CELLS`
— 16,384 — by default, a table of sixteen columns over a thousand rows, under 40 MB of
memory; the same number of cells each in a row of its own takes 65 MB.

The BBCode reader bounds its tags as well, before it makes a table: a tag takes some 400 bytes once lexed, and half a
megabyte of `[tr][td]x` took 80 MB before its cells were counted. The rows `[tr]` opened, the cells a row keeps — its
first sixty-four — and the cells it folds into its last are each counted against the budget as the tags are lexed,
and one more refuses the source the same way; more rows than the budget would add more cells than it to even out,
unless every row is empty.

```php
$reader = new BBCodeReader(maxTableCells: 65_536);   // larger tables, up to 250 MB
$compiler = new DefaultCompiler(maxTableCells: 4_096); // comments: small tables only
```
A UJO source is refused by the ceiling of `UjoReader` before the decoder of `phil/ujo` sees it.

The purifiers have a ceiling too, 4 MiB by default: see [The ceiling of an HTML purified](reference.md#the-ceiling-of-an-html-purified).

The ceiling bounds the time and the memory a reading takes whatever its source, before the limits of the document the
normalizer of `phil/ujo` checks afterwards — the number of blocks, the length of an HTML field. 1 MiB holds a long
chapter written by hand many times over; an application that takes longer texts raises it, one that takes comments
lowers it. A UJO document of the same chapter, with its block identifiers and its markup, needs more.

## The budget of nodes

What a megabyte is made of matters more than its length: a list item written `[*]a` is a megabyte's four bytes, and up to
two or three kilobytes once read, so that 800 KB of them took 400 MB. The readers of Markdown and BBCode count what they
parse a source into — in Markdown each block, list item and inline element, a run of `*` or `_` included; in BBCode each
tag, but the rows and cells of tables, which have [their own budget](#the-budget-of-table-cells) — and refuse the source
whole by `Exception\InputTooComplex`, whose `$budget` is `nodes` and `$limit` the budget, at the first one too many. The
budget is the `maxNodes` argument of each constructor, and of `DefaultCompiler`, which gives it to them:
`MarkupReader::DEFAULT_MAX_NODES` — 32,768 — by default, under 90 MB of memory whatever the nodes.

```php
$compiler = new DefaultCompiler(maxNodes: 2_048); // comments: a few hundred links and list items
```

The wikis and HTML have no such budget: their ceiling of bytes, their tables and the limits below bound them.

## The limits of the document

The normalizer of `phil/ujo` has limits of its own on the document a source makes: 10,000 blocks, the depth they nest,
the length of a text, the tags in it. A source that passes one is refused by `Exception\InputTooComplex` as well, whose
`$budget` is `document`, `$limit` the limit passed, and `getPrevious()` the exception of `phil/ujo`, which says where.
Catching `MarkupException` is enough to refuse what a visitor sends. A normalizer that refuses the document for any other
reason — a type a dialect makes and never registers, data of another shape — still throws the exception of `phil/ujo`:
that is a fault to fix.

## The budget of variables

A variable of BBCode, `[var=name]value[/var]`, or of a wiki, `<var name="value">` or `{{#vardefine:name|value}}`, is
defined once and written wherever it is used: a value of half a megabyte, used by a reference of a dozen bytes tens of
thousands of times, made a source under its ceiling into gigabytes. The readers of BBCode, MediaWiki, DokuWiki and
Creole count the bytes of the value each use writes, before it is copied, and refuse the source whole by
`Exception\InputTooComplex`, whose `$budget` is `expansion` and `$limit` the budget, once the uses of all its variables
together write more than the ceiling of the reader, its `maxBytes`: a document never holds more bytes of variables than
its source could hold. A variable never defined writes its tag as written and counts nothing.
