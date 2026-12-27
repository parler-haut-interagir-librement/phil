# Templates

The bundle ships five Twig templates and their English and French messages, in the `phil_bookmarks` domain. It has no
route and no controller: the application renders the templates from its own controllers, for the member signed in,
and puts its own forms, with their CSRF tokens, in the blocks the templates leave empty. TwigBundle finds the templates
under `@PhilBookmarks`.

## The bookmarks of a member

```php
return $this->render('@PhilBookmarks/bookmarks.html.twig', [
    'bookmarks' => $bookmarks->bookmarks($member, $listId, 51, $offset),
    'lists' => $lists->lists($member),
    'list' => null === $listId ? null : $lists->get($member, $listId),
    'target_urls' => $urls->of(...),
]);
```

| Variable | What it holds |
|---|---|
| `bookmarks` | The bookmarks from `Bookmarks::bookmarks()`. Required. |
| `lists` | The member's lists, from `BookmarkLists::lists()`; none by default. |
| `list` | The list shown; all the bookmarks when null, the default. |
| `list_urls` | The address of each list's page, by its identifier; a list shows unlinked without one. |
| `all_url` | The address of the page of all the bookmarks. |
| `target_urls` | The address of each target, by its key `type:id`; a label shows unlinked without one. |
| `previous_url`, `next_url` | The addresses of the previous and next pages; a link for each one not null. |
| `layout` | A layout defining the `head`, `title` and `content` blocks; `@PhilBookmarks/layout.html.twig` by default. |

Each bookmark shows its label, its date, its list, its reminder and its note, line breaks kept. A bookmark whose target
was removed says so, unlinked. The application overrides three blocks: `tools`, under the title, for its import and
export links; `list_actions`, under the lists; and `bookmark_actions`, which reads the bookmark from the `bookmark`
variable, for its forms to annotate, file, remind and remove.

## A shared list

```php
return $this->render('@PhilBookmarks/shared_list.html.twig', [
    'shared' => $lists->shared($token, $viewer),
    'target_urls' => $urls->of(...),
]);
```

The page shows the name of the list and its bookmarks, never the member nor the notes. Its address holds the secret,
so the page asks search engines to leave it out and sends no referrer, and its links carry `rel="noreferrer"`.
`target_urls`, `previous_url`, `next_url` and `layout` work as above.

## The import

```php
return $this->render('@PhilBookmarks/import.html.twig', ['preview' => $files->preview($member, $html)]);
// once the member confirms:
return $this->render('@PhilBookmarks/import.html.twig', ['preview' => $files->import($member, $html), 'done' => true]);
```

Each link of the file shows its title, address, date, note, tags, the list it goes to, that it is kept private — and
that the file marked it public, when it did — and its outcome. The `confirm` block holds the application's form to
import, shown only for a preview with a link to import.

## The export

```php
return $this->render('@PhilBookmarks/export.html.twig', ['omissions' => $files->omissions($member)]);
```

The page lists the bookmarks the file leaves out for want of an address, and those it holds without their reminder, or
says that the file holds everything. The `download` block holds the application's link to the file.

## The button

```twig
{{ include('@PhilBookmarks/toggle.html.twig', {
    bookmarked: kept['lesson:' ~ lesson.id] is defined,
    action: path('app_bookmark_toggle', {type: 'lesson', id: lesson.id}),
    token: csrf_token('bookmark'),
    label: lesson.title,
}) }}
```

A form that posts to the application's controller, which calls `Bookmarks::toggle()`; its button carries
`aria-pressed` and a label naming the target. It works without JavaScript. Read `kept` once per page with
`Bookmarks::among()`.

## Messages

The application overrides a message in its own `translations/phil_bookmarks+intl-icu.<locale>.php`, and a template in
`templates/bundles/PhilBookmarksBundle/`.

## The stylesheet

The bundle's layout has no inline style, so a strict content security policy holds. It loads
`bundles/philbookmarks/bookmarks.css`, which `bin/console assets:install` publishes and AssetMapper serves too, and
follows the light or dark theme of the reader. A layout of the application may load the same sheet: its rules apply
inside an element of the class `phil-bookmarks`.
