# Reading a page

The bytes of a page do not bound what reading it costs. PHP's HTML5 parser, `Dom\HTMLDocument`, follows the HTML
Standard: it opens again, in each new block, the formatting elements left open, with their attributes. Measured on
PHP 8.5:

| A page of | Holding | Costs |
|---|---|---|
| 9 KiB | 250 `<b>` left open, then 1,700 paragraphs | 180 MiB |
| 250 KB | 50,000 nested `<div>` | 3 seconds |
| 1 MB | 200,000 attributes in one tag | 100 seconds |

Running out of memory kills the process: no `catch` sees it, and a queue that starts again at the same page dies again.
`HtmlGuard` says so before the tree is built:

```php
use Dom\HTMLDocument;
use Phil\SafeHttp\HtmlGuard;

if (!HtmlGuard::accepts($page->body)) {
    return; // read as a page that did not answer
}

$document = HTMLDocument::createFromString($page->body, \LIBXML_NOERROR, 'UTF-8');
```

Give it the very bytes the parser reads, once cut.

## What it counts

One pass over the tags adds up what the tree takes at most: the elements, the texts, the attributes, the formatting
elements opened again, and the open elements and attributes the parser walks. The pass stops as soon as a budget is
spent.

| Budget | Value |
|---|---|
| Memory | `HtmlGuard::MAX_MEMORY`, 64 MiB, or the second argument of `accepts()`, for a process that has less left |
| Steps | `HtmlGuard::MAX_STEPS`, 50 million, or its third argument: a fraction of a second, 10,000 nested elements or 10,000 attributes in one tag |

An end tag the parser might ignore closes nothing in the count: a page with errors counts more than it costs. The
pages of ordinary sites stay far below; a page of 1 MiB made of tags alone, without text, is refused.

## What it refuses without counting

- A NUL or an escape byte: a page in UTF-16 or ISO-2022-JP hides its tags from a reader of bytes.
- Markup in a CDATA section, or in a `title`, a `style` or another text element inside `svg`, `math`, `select` or
  `frameset`: the parser reads it as tags or as text, by what came before.

It says nothing of what the page holds: scripts, links and texts stay those of another site.
