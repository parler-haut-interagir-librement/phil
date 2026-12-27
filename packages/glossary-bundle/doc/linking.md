# Linking

`Glossary::link()`, and the `glossary_link` filter in Twig, link the terms of a glossary in an HTML text:

```php
$html = $glossary->link($article->html(), $glossary->scope('en'));
```

```html
<p>Check the <a class="glossary-term" href="/en/glossary#isbn-13" data-glossary-term="isbn-13">ISBN-13</a>
before the <a class="glossary-term" href="/en/glossary#isbn" data-glossary-term="isbn"><abbr
title="International Standard Book Number">ISBN</abbr></a>.</p>
```

## What is linked

- **The first spelling of each term**, by default; `linking.first_only: false` links every one. A later spelling of
  a term already linked stays as it is.
- **The longest spelling** where two start at the same place: `ISBN-13` before `ISBN`. The order the terms were
  created in changes nothing.
- **Whole words**: `ISBN` never inside `ISBNs` unless `ISBNs` is a spelling too, nor inside `xISBN`.
- **Without case**, Unicode-aware, unless the term says the case counts. Accents always count: `côte` is not `cote`.
- **In both forms of Unicode**: `é` as one character, or as `e` followed by its accent, as text copied from a PDF often
  is. A letter with two accents of which only one is composed is not recognised.
- **Through the forms of HTML text**: a space of a spelling matches any run of white space or no-break spaces,
  written as characters or as `&nbsp;`; an apostrophe matches `'`, `’` and their entities; a hyphen matches `-`, `‐`
  and `‑`; `&`, `<`, `>` and `"` match their entities, so `R&D` is found in `R&amp;D`.
- **The text as written**: the link wraps the spelling found, its case, its entities and its Unicode form kept.
- **Up to `linking.max_links`** links per text, 50 by default.

The terms excepted by the caller are never linked, and their spellings still take their text: the glossary page passes
the slug of the term it defines, so that the definition of `ISBN` links `ISBN-13` but not itself.

```php
$glossary->link($definitionHtml, $scope, except: ['isbn']);
```

## What is never read

- Headings (`h1` to `h6`), links, `abbr`, `dfn`, `code`, `pre`, `kbd`, `samp`, `var`, `button`, `label`, `select`,
  `option`, `svg`, `math`, `template` and `object`; `linking.skip` adds elements of the application.
- The raw text of `script`, `style`, `textarea`, `title`, `iframe`, `noscript` and the other raw text elements, up to
  their end tag, even written `<script/>`.
- Tags, attributes, comments, doctypes and processing instructions.
- The content of any element marked `data-glossary="off"`.

## The text read

The text is the application's HTML: an escaped plain text, Markdown already rendered, a sanitised document. It is
read, never rebuilt: the linker inserts its marks and leaves every other byte in place. At the first `<` that opens
what looks like a tag but cannot be read as one, as `<div title="x>`, reading stops and the rest of the text is left
as it is, rather than risk writing inside a tag.

A text longer than `linking.max_length` (1,000,000 bytes by default), or not valid UTF-8, comes back unchanged.

## The marks

| The term | Its mark |
|---|---|
| Has an address | `<a class="glossary-term" href="…" data-glossary-term="slug">…</a>`, with `<abbr title="…">` inside when it has an expansion. |
| Has no address, has an expansion | `<abbr class="glossary-term" data-glossary-term="slug" title="…">…</abbr>` |
| Has neither | `<span class="glossary-term" data-glossary-term="slug">…</span>` |

The link goes to the anchor of the term on the glossary page, where its definition is written: it works from the
keyboard and on a touch screen. A tooltip, if the application adds one through `data-glossary-term`, is only a plus.

An address is a path of the site (`/glossary#isbn`, never `//host`), a fragment (`#isbn`) or an absolute `http` or
`https` address read by `phil/url`; anything else, as `javascript:`, gives no address. Every attribute is escaped.

## Speed

The spellings are indexed by their first word: a text is split into words once, and only the spellings that start with
a word of the text are tried there, longest first, by one anchored expression per first word. A glossary of 2,000
terms links a 6 KB article in under a millisecond; the compiled glossary sits in the cache pool. The rare spellings
that start with neither a letter nor a digit, as `.NET`, are tried over the whole text.
