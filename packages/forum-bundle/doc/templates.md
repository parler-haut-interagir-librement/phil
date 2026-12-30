# Templates

The bundle ships three Twig templates and their English and French messages, in the `phil_forum` domain. It has no route
and no controller: the application renders the templates from its own controllers, which read `ForumPages`, and puts
its own forms, with their CSRF tokens, in the blocks the templates leave empty. TwigBundle finds the templates under
`@PhilForum`.

## The threads of a forum

```php
return $this->render('@PhilForum/threads.html.twig', [
    'forum' => $forum,
    'threads' => $pages->threads($forum->key(), $sort, $member, 31, $offset),
    'sort' => $sort,
    'sort_urls' => array_column(array_map(
        fn (ThreadSort $other): array => [$other->value, $this->generateUrl('forum', ['key' => $forum->key(), 'sort' => $other->value])],
        ThreadSort::cases(),
    ), 1, 0),
    'names' => $names->of(...),
]);
```

| Variable | What it holds |
|---|---|
| `forum` | The `Forum`. Required. |
| `threads` | The threads from `ForumPages::threads()`, the pinned first. Required. |
| `sort` | The `ThreadSort` of the listing. Required. |
| `sort_urls` | The address of each order, by the value of its `ThreadSort`; the current one shows unlinked. None by default. |
| `thread_route` | The route of a thread's page, given `id`; `phil_forum_thread` by default. |
| `names` | The names shown for member identifiers; the identifier when absent. |
| `breadcrumbs` | The forums above this one, from the top, each as `{title, url}`; none by default. |
| `subforums` | The forums right under this one, each as `{title, url}`; none by default. |
| `previous_url`, `next_url` | The addresses of the previous and next pages; a link for each one not null. |
| `layout` | A layout defining the `head`, `title` and `content` blocks; `@PhilForum/layout.html.twig` by default. |

Each thread shows whether it is pinned, its title, its link, its tags, its replies and votes, whether it is closed,
archived or hidden, its author and its latest activity. A hidden thread only comes for a moderator. The `start_thread`
block, above the orders, is where the application puts its link or form to start a thread.

## A page of a thread

```php
$page = $pages->page($id, $member, $sort, 50, $offset);

if ($page->redirected) {
    return $this->redirectToRoute('forum_thread', ['id' => $page->thread->id()], 301);
}

return $this->render('@PhilForum/thread.html.twig', [
    'page' => $page,
    'voted' => null === $member ? [] : $pages->votedBy($member, $page),
    'forum_url' => $this->generateUrl('forum', ['key' => $page->thread->forum()]),
    'names' => $names->of(...),
]);
```

| Variable | What it holds |
|---|---|
| `page` | The `ThreadPage`. Required. |
| `voted` | The posts the reader voted for, from `ForumPages::votedBy()`; none by default. |
| `history_urls` | The addresses of the former texts, by the identifier of the post; its mention *edited* becomes a link. None by default: give those of the posts whose former texts the reader may read. |
| `sort_urls` | The address of each order of the replies, by the value of its `PostSort`; none by default. |
| `forum_url` | The address of the thread's forum, for a link back; none by default. |
| `names` | The names shown for member identifiers; the identifier when absent. |
| `previous_url`, `next_url` | The addresses of the previous and next pages of replies. |
| `layout` | A layout defining the `head`, `title` and `content` blocks; `@PhilForum/layout.html.twig` by default. |

The page shows the thread — pinned, closed, archived or hidden, its timer and its slow mode, its link, its tags, its
body —, then its replies, each with the anchor `post-<id>`. A reply links to the post it answers when that post is on
the page, and says the post is on another page otherwise. A link a member gave carries
`rel="ugc nofollow noopener noreferrer"`.

The bodies are in the application's format, so the template shows them as plain text, line breaks kept. The
application overrides four blocks, which read the post from the `post` variable:

```twig
{% extends '@PhilForum/thread.html.twig' %}

{% block post_body %}{{ post.body|markdown_to_html|sanitize_html }}{% endblock %}

{% block post_actions %}
    <form method="post" action="{{ path('forum_vote', {id: post.id}) }}">
        <input type="hidden" name="_token" value="{{ csrf_token('forum-vote') }}">
        <button>{{ 'Vote'|trans }}</button>
    </form>
{% endblock %}

{% block reply_form %}{{ form(reply_form) }}{% endblock %}
```

`post_body` renders for the thread when it has a body and for each reply; `thread_actions` once, under the thread;
`post_actions` under each reply. `reply_form` renders only while the thread is neither closed nor archived.

## The former texts of a post

```php
return $this->render('@PhilForum/history.html.twig', [
    'former_texts' => $pages->history($id, $member),
    'thread_url' => $this->generateUrl('forum_thread', ['id' => $id]),
    'names' => $names->of(...),
]);
```

| Variable | What it holds |
|---|---|
| `former_texts` | The texts from `ForumPages::history()`, which refuses anyone but the author and the moderators. Required. |
| `post` | The post, for the date of the text posted first; that text has no date without it. |
| `thread_url` | The address of the post, for a link back; none by default. |
| `names` | The names shown for member identifiers; the identifier when absent. |
| `layout` | A layout defining the `head`, `title` and `content` blocks; `@PhilForum/layout.html.twig` by default. |

## Messages

The application overrides a message in its own `translations/phil_forum+intl-icu.<locale>.php`, and a template in
`templates/bundles/PhilForumBundle/`.

## The stylesheet

The bundle's layout has no inline style, so a strict content security policy holds. It loads
`bundles/philforum/forum.css`, which `bin/console assets:install` publishes and AssetMapper serves too, and follows the
light or dark theme of the reader. A layout of the application may load the same sheet: its rules apply inside an
element of the class `phil-forum`.
