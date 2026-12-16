# Links

## The syntax

| Written | Points to |
|---|---|
| `[[Linear algebra]]` | The page whose slug is that of the title |
| `[[Linear algebra\|the algebra]]` | The same page, shown as "the algebra" |
| `[[Linear algebra#Proof]]` | A heading of that page |
| `[[Linear algebra#Proof\|the proof]]` | The same heading, with a label |

A link sits on one line. Its title follows the rules of a title; a link whose title breaks them, or leaves no slug,
stays plain text, and so does `[[#anchor]]`. The links are read in the text fields of the blocks — the strings under
`text`, `content`, `caption`, `title` and `message`, and the strings of lists — with their character references
decoded; the blocks of `skipped_block_types` are never read. At most 500 links are read in one page.

## The index

The links of the latest revision are indexed at each save, each target once, the page itself left out. They give:

```php
$wiki->backlinks($pageId, reader: 'member-42'); // the pages linking to it, by its slug or a former slug
$wiki->wanted('course-12');                     // titles linked to that no page holds, the most linked first
$wiki->orphans('course-12');                    // pages no link points to
```

A backlink to a page the reader may not open never takes a place in the list. A wanted title counts only the links
of the pages the reader may open — of the first thousand of them by identifier —, so a title written in a private page
is never listed to a reader who may not open it.

## Suggestions for a mistyped title

`suggest()` returns the pages whose slug is within one or two edits of a title no page holds — one for a short slug —,
the closest first, among the first 5,000 slugs of the wiki:

```php
$wiki->suggest('course-12', 'Linear algebar'); // [Linear algebra]
```

## Linking titles

`TitleLinker` finds the titles of the other pages in the text of a page and links them: whole words, whatever their
case, each title once at its first place, the longest title first when two overlap, outside headings, code, links and
the `[[ ]]` links already written. A page the text links to already is not proposed again. Linking runs on the latest
revision, so it runs again on an old page when new pages are written. Only the pages the reader may open are proposed,
and only those the member applying may open are linked.

```php
$proposals = $linker->propose($pageId);                 // LinkProposal: block, slug, title, text
$linker->apply($pageId, 'member-42');                   // every proposal, as a new revision
$linker->apply($pageId, 'member-42', ['linear-algebra']); // only those chosen
```

At most 2,000 titles are looked for, in alternations of a hundred.

## Rendering

`WikiLinkRenderer` turns the `[[ ]]` links of rendered HTML into anchors, reading the existence of every target in one
query:

```php
$html = $renderer->render($ujo->toHtml($revision->content()), 'course-12');
```

```html
<a class="wiki-link" href="/wiki/course-12/linear-algebra">Linear algebra</a>
<a class="wiki-link is-wanted" href="/wiki/course-12/new?title=Proofs" rel="nofollow">Proofs</a>
```

The label is escaped again; links inside tags, anchors, code and preformatted text stay as written. The addresses come
from `routes` or from the application's `PageUrlsInterface`. The renderer tells a page that exists from one that does
not, whatever the reader: a wiki whose policy hides some pages renders their links as the application chooses.
