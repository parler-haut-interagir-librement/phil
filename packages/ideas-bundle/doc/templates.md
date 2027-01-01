# Templates

The bundle ships three Twig templates and their English and French messages, in the `phil_ideas` domain. It has no
route and no controller: the application renders the templates from its own controllers, which read `IdeaPages`,
`Ideas` and `Statuses`, and puts its own forms, with their CSRF tokens, in the blocks the templates leave empty.
TwigBundle finds the templates under `@PhilIdeas`.

## The ideas of a board

```php
$ideas = $pages->list('product', $sort, null, 31, $offset);

return $this->render('@PhilIdeas/ideas.html.twig', [
    'board' => 'Product ideas',
    'ideas' => $ideas,
    'sort' => $sort,
    'sort_urls' => $sortUrls, // 'hot' => '/ideas?sort=hot', ...
    'supported' => null === $member ? [] : $supports->supportedAmong($member, array_map(fn (Idea $idea): string => $idea->id(), $ideas)),
    'idea_urls' => $ideaUrls, // idea id => address of its page
    'support_url' => $supportUrls, // idea id => address of the support form
    'token' => $csrf->getToken('support')->getValue(),
]);
```

| Variable | What it holds |
|---|---|
| `board` | The title of the board. Required. |
| `ideas` | The ideas from `IdeaPages::list()` or `IdeaPages::roadmap()`. Required. |
| `sort` | The `IdeaSort` of the listing. Required. |
| `sort_urls` | The address of each order, by the value of its `IdeaSort`; the current one shows unlinked. None by default. |
| `status_urls` | The address of the listing kept to each status, by the value of its `IdeaStatus`; none by default. |
| `status` | The `IdeaStatus` the listing is kept to, which shows unlinked; none by default. |
| `idea_urls` | The address of each idea's page, by id; the title shows unlinked for an idea left out. |
| `names` | The names shown for member identifiers; the identifier when absent. |
| `supported` | The ids of the ideas the member supports; none by default. |
| `support_url` | The address of the support form of each idea, by id; the count shows alone for an idea left out. |
| `token` | The CSRF token of the support forms, with `support_url`. |
| `previous_url`, `next_url` | The addresses of the previous and next pages; a link for each one not null. |
| `layout` | A layout defining the `head`, `title` and `content` blocks; `@PhilIdeas/layout.html.twig` by default. |

Each idea shows its supports, its title, its status, whether it was answered, its author and its date. The
`submit_idea` block, above the orders, is where the application puts its link or form to submit an idea.

## An idea's page

```php
$idea = $ideas->show($id); // the canonical idea when $id was merged

return $this->render('@PhilIdeas/idea.html.twig', [
    'idea' => $idea,
    'updates' => $statuses->history($idea->id()),
    'merged_from' => $idea->id() === $id ? null : $asked->title(),
]);
```

| Variable | What it holds |
|---|---|
| `idea` | The `Idea`. Required. |
| `updates` | Its changes of status and responses, from `Statuses::history()`; none by default. |
| `merged_from` | The title of the idea asked for, when it was merged into this one; a notice says so. |
| `supported`, `support_url`, `token` | As on the board, for this idea alone; without `support_url`, the count shows alone. |
| `names` | The names shown for member identifiers; the identifier when absent. |
| `board_url` | The address of the board, for the way back; none by default. |
| `layout` | As on the board. |

The page shows the status, the author, the date and whether the idea was edited; the support button; the body; the
official response with who gave it and when, or, while none is given, the notice that the idea reached the threshold;
then the history. The body shows as plain text, its lines kept, until the application overrides the `idea_body` block
with its own Markdown rendering. Its forms go in `idea_actions` — edit, change of status, merge — and `comments`.

## The support button

```twig
{{ include('@PhilIdeas/support.html.twig', {idea: idea, supported: supported, action: path('idea_support', {id: idea.id}), token: token}) }}
```

A plain form whose button carries `aria-pressed` and a label: it works without JavaScript, and a Stimulus controller may
send it in the background and flip `aria-pressed`. Its label starts with the count it shows, then says what it does and
names the idea. A controller that changes the count changes the label too. An idea no longer considered — done,
declined, merged — takes no support, so its count shows without a button.

## Changing the pages

Override a template in `templates/bundles/PhilIdeasBundle/`, or extend it and fill its blocks. Pass `layout` to put the
page in the application's.

## The stylesheet

The bundle's layout has no inline style, so a strict content security policy holds. It loads
`bundles/philideas/ideas.css`, which `bin/console assets:install` publishes and AssetMapper serves too, and follows the
light or dark theme of the reader. A layout of the application may load the same sheet: its rules apply inside an
element of the class `phil-ideas`.
