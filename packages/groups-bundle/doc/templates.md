# Templates

The bundle ships two Twig templates and their English and French messages, in the `phil_groups` domain. Its own
[pages](pages.md) render them; an application that turns the pages off renders them from its own controllers, which
decide who sees what through `GroupPages`, and puts its own forms, with their CSRF tokens, in the blocks the templates
leave empty. TwigBundle finds the templates under `@PhilGroups`.

## The page of a group

```php
$page = $pages->page($slug, $member);

return $this->render('@PhilGroups/group.html.twig', [
    'page' => $page,
    'members' => $page->contentVisible ? $pages->members($page->group->id(), $member) : [],
    'requests' => null === $member ? [] : $pages->requests($page->group->id(), $member),
    'names' => $names->of(...),
]);
```

| Variable | What it holds |
|---|---|
| `page` | The `GroupPage`. Required. |
| `members` | The active members from `GroupPages::members()`; none by default. |
| `requests` | The requests from `GroupPages::requests()`, shown only to whoever manages the members; none by default. |
| `names` | The names shown for member identifiers; the identifier when absent. |
| `tab_parameters` | The route parameters of the module tabs; `{slug: group.slug}` by default. |
| `layout` | A layout defining the `title` and `content` blocks; `@PhilGroups/layout.html.twig` by default. |

The page shows the name, the visibility, the way of joining, the number of members, the person's role or pending
status, then — when the content shows — the description, the tabs of the active modules, the members and the requests.
An outsider of a private group sees the card and a line saying that only members see the content.

The `actions` block, below the status, is where the forms to join, ask, accept an invitation or leave go:
`GroupPage::canJoin()` says whether to offer joining. The `request_actions` block, inside each request, is where the
form that approves it goes. The bundle's `page.html.twig` fills both.

```twig
{% extends '@PhilGroups/group.html.twig' %}

{% block actions %}
    {% if page.canJoin %}
        <form method="post" action="{{ path('group_join', {slug: page.group.slug}) }}">
            <input type="hidden" name="_token" value="{{ csrf_token('group-join') }}">
            <button>{{ 'Join'|trans }}</button>
        </form>
    {% endif %}
{% endblock %}
```

## The directory

```php
return $this->render('@PhilGroups/directory.html.twig', [
    'groups' => $pages->directory(51, $offset),
    'next_url' => $hasNext ? $this->generateUrl('groups', ['page' => $page + 1]) : null,
]);
```

| Variable | What it holds |
|---|---|
| `groups` | The groups from `GroupPages::directory()`. Required. |
| `group_route` | The route of a group's page, given `slug`; `phil_groups_group` by default. |
| `previous_url`, `next_url` | The addresses of the previous and next pages; a link for each one not null. |
| `create_url` | The address of the form that creates a group; a link when not null. |
| `layout` | A layout defining the `title` and `content` blocks; `@PhilGroups/layout.html.twig` by default. |

## Messages

The application overrides a message in its own `translations/phil_groups+intl-icu.<locale>.php`, and a template in
`templates/bundles/PhilGroupsBundle/`. A module tab's label is translated in the default domain, as `phil/spaces`
gives it.

## The stylesheet

The bundle's layout has no inline style, so a strict content security policy holds. It loads
`bundles/philgroups/groups.css`, which `bin/console assets:install` publishes and AssetMapper serves too, and follows
the light or dark theme of the reader. A layout of the application may load the same sheet: its rules apply inside an
element of the class `phil-groups`.
