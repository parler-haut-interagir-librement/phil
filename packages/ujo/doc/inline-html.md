# Inline HTML

UJO (Universal JSON Output) keeps inline formatting inside its texts as HTML: `Hello <b>world</b>`. A block editor's own
sanitizer runs in the writer's browser, which a request can skip; phil/ujo sanitizes every HTML value again on the
server, field by field, when a document is normalized and again when it is rendered.

## The sanitizer

`InlineSanitizer::sanitize($html, $profile)` reads the fragment token by token — text, start tags with their
attributes, end tags, comments — as the HTML5 tokenizer reads it, and writes back only what the profile allows, in one
canonical form:

- text is decoded, then escaped again: `&eacute;` becomes `é`, `<` becomes `&lt;`;
- character references are decoded as HTML5 decodes them: a legacy name keeps working without its semicolon — `&amp`,
  `&copy`, the `&not` of `&notin` —, except in an attribute before a letter, a digit or `=`, so `?a=1&copy=2` keeps
  its query; a number needs no semicolon; `&#0;`, a surrogate and a number past U+10FFFF become U+FFFD, and a C1
  control the character windows-1252 puts there, `&#128;` the `€`;
- a NUL between tags is dropped, as a browser ignores it, and becomes U+FFFD in an attribute, in the text of an
  element below and in that of a formula, outside its tokens `mi`, `mo`, `mn`, `ms` and `mtext`;
- the content of `xmp`, `plaintext`, `noembed` and `noframes` is text, `<xmp><b>` shows `<b>`: up to the element's
  end tag, or to the end of the fragment for `plaintext`; the content of `script`, `style`, `iframe`, `noscript`,
  `textarea` and `title` ends at their end tag the same way, even inside what looks like an attribute;
- a tag's name runs to a space, `/` or `>`, as in HTML5: `<b<p>` is an element named `b<p`, unwrapped;
- a value is quoted only when a quote opens it: `title=a"b` is `a"b`, and the tag ends at the next `>`;
- a tag the end of the fragment cuts, `a<b` or `<b title="x`, is dropped, as a browser drops it;
- an element no tool of the profile writes is unwrapped: its text stays;
- `script`, `style`, `iframe`, `object`, `embed`, `template`, `noscript`, `textarea`, `select`, `svg`, `math`, `title`,
  `head`, `frameset`, `frame`, `applet`, `audio`, `video`, `canvas`, `form` and `annotation-xml` are dropped with
  their content, unless the profile reads them: `rich` and `mathml` read `math`; the content runs to the end tag that
  closes the element, not that of one it holds, `<template><template></template>…</template>`; `<svg/>` and
  `<math/>` hold nothing;
- a tool kept only `within` other elements is unwrapped elsewhere: a ruby's `<rt>` outside a `<ruby>`, an element of
  MathML outside a `<math>`;
- comments are dropped: `<!-- -->`, closed by `-->`, `--!>` or the end, the abrupt `<!-->` and `<!--->`, and the bogus
  comments `<!doctype …>`, `<![CDATA[…]]>`, `<?…>` and `</ …>`; `</>` is ignored;
- attributes a tool does not name are dropped, those it names are cleaned, and an element missing a required one is
  unwrapped;
- elements are closed in order: a stray end tag is ignored, an element left open is closed, and a link is never
  nested in a link.

`InlineSanitizer::toText($html)` gives the decoded text without elements, a `<br>` as a new line.

## The ceiling of a fragment

`sanitize()` and `toText()` refuse a fragment longer than the sanitizer's ceiling before they read it: they throw
`Exception\InputTooLarge`, which says the length of the fragment and the ceiling in `$bytes` and `$limit`, and never cut
the fragment to fit. The ceiling is counted in bytes. It is the `maxBytes` argument of the constructor, kept by
`withProfile()`, `InlineSanitizer::DEFAULT_MAX_BYTES` by default: 4 MiB, the ceiling of `JsonDecoder`, so that no
field of a document the decoder reads is refused.

Every path that reads inline HTML reads it through a sanitizer, and its ceiling: the `Normalizer`, the `HtmlRenderer`
and `PlainText`, each given the sanitizer it uses — a document built in PHP, never decoded, is bounded as one read from
JSON is:

```php
$sanitizer = new InlineSanitizer(maxBytes: 262_144);   // 256 KiB
$normalizer = new Normalizer(sanitizer: $sanitizer);
$renderer = HtmlRenderer::default($sanitizer);
$text = new PlainText(sanitizer: $sanitizer);
```

The normalizer also holds each HTML field to `maxHtmlLength` characters, 100,000 by default, checked before the
sanitizer reads it.

## The budgets of a fragment

Within its ceiling, a fragment is bounded in the work it costs as well. The sanitizer finds the tags one at a time,
from where the last one ended, and holds only the elements still open:

| Budget | Counts | Default | Refused by |
|---|---|---|---|
| `maxTokens` | the tags and comments of the fragment — those of dropped elements included —; text costs nothing | `InlineSanitizer::DEFAULT_MAX_TOKENS`, 100,000 | `sanitize()` and `toText()` |
| `maxDepth` | the elements open at once; a void element (`br`, `hr`, `img`, `wbr`) opens no level, and an element closed gives its level back | `InlineSanitizer::DEFAULT_MAX_DEPTH`, 512 | `sanitize()` |

Past a budget, the sanitizer throws `Exception\InputTooComplex` at once, without reading the rest: `$budget` says
`tokens` or `depth`, and `$limit` its value. A fragment is never cut to fit. The defaults refuse no field the normalizer
accepts — 100,000 characters hold fewer tags than the budget — and no tree deeper than a browser builds. Both are
arguments of the constructor, kept by `withProfile()`:

```php
$sanitizer = new InlineSanitizer(maxBytes: 262_144, maxTokens: 10_000, maxDepth: 64);
```

## Profiles

| Profile | Keeps |
|---|---|
| `rich` | the inline tools below — the profile of every HTML value of the types |
| `plain` | nothing but text |
| `mathml` | one formula of MathML Core: `<math>` and the elements it holds, the field of a `math` block's `mathml` |
| `raw` | the inline tools, and the elements of a page's structure: paragraphs, headings, lists, quotes, code, tables with `colspan` and `rowspan`, figures, images with `src`, `alt`, `width` and `height`, definition lists, sections, details — no class, style or event anywhere |

## Inline tools of `rich`

| Tool | Read from | Written as |
|---|---|---|
| bold | `strong`, the strong importance; `b`, the stylistic offset — kept apart | `<strong>`; `<b>` |
| icon | `i[data-icon]`, a reference `set:name` | `<i data-icon="fa:dragon">` |
| italic | `em`, the stress emphasis; `i`, the alternate voice — kept apart | `<em>`; `<i>` |
| underline | `u` | `<u class="cdx-underline">` |
| strikethrough | `s`, `strike`, `del` | `<s class="cdx-strikethrough">` |
| marker | `mark` | `<mark class="cdx-marker">` |
| inline code | `code`, `span.inline-code` | `<code class="inline-code">` |
| mention | `a[data-mention]`, a reference `kind:id`, optional `href` | `<a href data-mention="user:42">` |
| wiki link | `a[data-ref]`, a reference, optional `href` | `<a href data-ref="page:7">` |
| link | `a` with an `href` that is `http`, `https`, `mailto`, `tel`, `sms`, `geo`, `xmpp`, `matrix`, `viber` or relative — a `tel` or `sms` a number, a `geo` coordinates —; `target="_blank"`; `rel` among `nofollow`, `noopener`, `noreferrer`, `ugc`, `sponsored`, `external` | `<a href target rel>` |
| footnote reference | `sup[data-footnote]` | `<sup data-footnote="fn1">` |
| superscript, subscript | `sup`, `sub` | `<sup>`, `<sub>` |
| line break | `br` | `<br>` |
| text colour | `span.text-color` with `data-color`, a token of the look | `<span class="text-color" data-color="accent">` |
| tooltip | `span.cdx-tooltip` with `data-tooltip` | `<span class="cdx-tooltip" data-tooltip>` |
| annotation | `span.cdx-annotation` with `data-title`, `data-text` | `<span class="cdx-annotation" data-title data-text>` |
| spoiler | `span.spoiler` | `<span class="spoiler">` |
| horizontal space | `span[data-hspace]`, a CSS length | `<span data-hspace="100px">` |
| abbreviation | `abbr` with its `title` | `<abbr title="Game master">` |
| language | `span[lang]`, `span[dir]`, `bdi`, `bdo`; `lang` a BCP 47 tag, `dir` `ltr`, `rtl` or `auto`; one of the two at least | `<span lang="en" dir="ltr">` |
| ruby | `ruby`, its readings `rt` and their fallback `rp` inside it | `<ruby>漢字<rp>(</rp><rt>かんじ</rt><rp>)</rp></ruby>` |
| inline math | `math` with `display`, and inside it the elements of MathML Core — `mrow`, `mi`, `mn`, `mo`, `mtext`, `ms`, `mfrac`, `msqrt`, `mroot`, `msub`, `msup`, `msubsup`, `munder`, `mover`, `munderover`, `mmultiscripts`, `mprescripts`, `none`, `mtable`, `mtr`, `mtd`, `mspace`, `mpadded`, `mphantom`, `mstyle`, `merror`, `semantics`, `annotation` — with their own attributes, keywords and lengths only | `<math><mi>x</mi></math>` |

Free colours — `<font color>`, `style="color:…"` — are unwrapped: a colour is a token the look defines.

The bold and italic tools each write two elements, as HTML tells them apart and as screen readers and search engines
read them: `<strong>` and `<em>` carry meaning, `<b>` and `<i>` only a style. Editor.js writes `<b>` and `<i>`; HTML
written elsewhere keeps its `<strong>` and `<em>`. The two tools of a pair share their name, so
`InlineProfile::without('bold')` leaves out both.

## Adding a profile or a tool

```php
$profile = InlineProfile::rich()
    ->without('marker')
    ->with(new InlineTool('keyboard', 'kbd', ['kbd']));

$sanitizer = new InlineSanitizer(['rich' => $profile, 'caption' => InlineProfile::plain()]);
```

An `InlineTool` has a name, the tag it writes, the patterns it reads — `span`, `span.class`, `a[attribute]` —, an
optional class it writes, the attributes it keeps with an `AttributeValue` each — `Link`, `Media`, `Token`, `Reference`,
`Text`, `Target`, `Rel`, `Length`, `Number` —, and the attributes it requires. A profile tries its tools in order: a
narrower pattern comes before a wider one. Give the sanitizer to both `Normalizer` and `HtmlRenderer`.

No tool keeps an event handler: a tool whose attributes name one starting with `on` — `onclick`, `OnMouseOver` —
throws `InvalidConfiguration` when it is built, so that no allow list, written by hand or read from configuration,
lets script through. An `onclick` written in a document is dropped with every other attribute no tool keeps.

## Why its own sanitizer

`phil/markup` purifies whole documents at a level — `basic`, `forum`, `all` — through `symfony/html-sanitizer`. UJO
needs less and more: a rule per field rather than per document, the classes and data attributes of the Editor.js
inline tools kept exactly, and a canonical form so that a stored document compares equal to itself. And the readers of
`phil/markup` convert other formats into UJO, so phil/ujo cannot depend on it. An application that wants a second
pass may give the rendered HTML to `phil/markup`'s purifier at the `all` level; with the default profiles nothing is
removed by it.
