# Templates

The bundle ships three Twig templates and their English and French messages, in the `phil_wiki` domain. It has no route
and no controller: the application renders the templates from its own controllers, renders the content of a page in
its own format, and puts its own forms, with their CSRF tokens, in the blocks the templates leave empty. TwigBundle
finds the templates under `@PhilWiki`.

## A page

```php
$view = $wiki->open($wikiKey, $slug, $member);
$id = $view->page->id();

return $this->render('@PhilWiki/page.html.twig', [
    'view' => $view,
    'body_html' => $renderer->render($this->ujo->toHtml($view->revision->content()), $wikiKey),
    'ancestors' => $wiki->ancestors($id, $member),
    'children' => $wiki->children($wikiKey, $id, $member),
    'categories' => $wiki->categoriesOf($id, $member),
    'backlinks' => $wiki->backlinks($id, $member),
    'history_url' => $this->generateUrl('app_wiki_history', ['id' => $id]),
    'protection' => $decider->decide($id, Gesture::Edit, $viewers->viewerOf($member)),
]);
```

| Variable | What it holds |
|---|---|
| `view` | The `PageView` from `WikiPages::open()` or `get()`. Required. |
| `body_html` | The content of the revision rendered as HTML, links included, shown as it is: the application renders and sanitizes it. Required. |
| `ancestors` | The pages above, from the top, for the breadcrumbs; none by default. |
| `children` | The pages right under this one; none by default. |
| `categories` | The categories of the page; none by default. |
| `backlinks` | The pages that link to this one; none by default. |
| `history_url` | The address of the history of the page; no link without it. |
| `protection` | The `ProtectionDecision` of the reader for editing, when `phil/page-protection` protects the pages; the protection flag of the page otherwise. |
| `page_route` | The route of a page, given `wiki` and `slug`; `phil_wiki_page` by default. |
| `category_route` | The route of a category, given `wiki` and `category`; `phil_wiki_category` by default. |
| `names` | The names shown for member identifiers; the identifier when absent. |
| `layout` | A layout defining the `head`, `title` and `content` blocks; `@PhilWiki/layout.html.twig` by default. |

The page shows its breadcrumbs, its level, the slug it was reached by after a rename, its protection, its content, its
latest revision and its author, then its categories, the pages under it and the pages that link to it. With
`protection`, the notice says whether the reader may edit the page, its reason, its end and whether it comes from a
page that includes this one. The application puts its links and forms to edit, move, protect and delete in the
`page_actions` block, which reads the page from the `page` variable.

## The history

```php
return $this->render('@PhilWiki/history.html.twig', [
    'page' => $view->page,
    'revisions' => $revisions->history($id, $member, 51, $offset),
]);
```

| Variable | What it holds |
|---|---|
| `page` | The `Page`. Required. |
| `revisions` | The revisions from `Revisions::history()`, the newest first. Required. |
| `page_route` | The route of a page, as above. |
| `compare_route` | The route of a comparison, given `id`, `from` and `to`; `phil_wiki_compare` by default. |
| `names`, `previous_url`, `next_url`, `layout` | As above, and the addresses of the newer and older pages. |

Each revision shows its number, its author, its date, its size, the revision it restores and its summary, and links to
its changes from the one before. Its anchor is `revision-<number>`. The `revision_actions` block, which reads the
revision from the `revision` variable, holds the application's form to restore it. An erased revision shows its
number, its author, its date and when it was erased only, without `revision_actions`, and no comparison links to it.

## A comparison

```php
return $this->render('@PhilWiki/compare.html.twig', [
    'page' => $view->page,
    'from' => $revisions->revision($id, $from, $member),
    'to' => $revisions->revision($id, $to, $member),
    'diff_html' => $revisions->compareHtml($id, $from, $to, $member),
    'history_url' => $this->generateUrl('app_wiki_history', ['id' => $id]),
]);
```

The page shows both revisions, their authors, dates and summaries, then the changes of `Revisions::compareHtml()`, as
they are: the layout marks the text added (`<ins>`) and removed (`<del>`) by more than colour. `page_route`, `names`
and `layout` work as above.

## Messages

The application overrides a message in its own `translations/phil_wiki+intl-icu.<locale>.php`, and a template in
`templates/bundles/PhilWikiBundle/`.

## The stylesheet

The bundle's layout has no inline style, so a strict content security policy holds. It loads
`bundles/philwiki/wiki.css`, which `bin/console assets:install` publishes and AssetMapper serves too, and follows the
light or dark theme of the reader. A layout of the application may load the same sheet: its rules apply inside an
element of the class `phil-wiki`.
