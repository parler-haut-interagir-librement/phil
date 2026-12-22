# Pages

With TwigBundle and SecurityBundle, the bundle serves the pages of the groups: the directory, the page of a group, the
form that creates or changes a group, and the forms that join, leave and approve a request. The application imports
the routes where it wants them:

```yaml
# config/routes/phil_groups.yaml
phil_groups:
    resource: '@PhilGroupsBundle/config/routes.php'
    prefix: /groups
```

`phil_groups.pages.enabled: false` turns the pages off; the application then renders the
[templates](templates.md) from its own controllers.

## Routes

| Route | Path | Method | What it does |
|---|---|---|---|
| `phil_groups_directory` | `/` | GET | The public and private groups, by name, 50 a page (`?page=`). |
| `phil_groups_create` | `/new` | GET, POST | The form that creates a group. |
| `phil_groups_group` | `/{slug}` | GET | The page of a group, as the reader sees it. |
| `phil_groups_edit` | `/{slug}/edit` | GET, POST | The form that changes a group, for its organizers. |
| `phil_groups_join` | `/{slug}/join` | POST | Joins, asks to join, or accepts an invitation. |
| `phil_groups_leave` | `/{slug}/leave` | POST | Leaves, withdraws a request, or declines an invitation. |
| `phil_groups_approve` | `/{slug}/approve` | POST | Approves the request of the member the form names. |

`/new` answers before a group's page, so `new` is refused as the slug of a group.

## Who sees and does what

Anyone reads the directory and the page of a group, as `GroupPages` lets them: an outsider of a private group sees its
card, and a secret group is not found (`404`) by whoever is neither a member nor invited. A signed-out reader is told
to sign in to join.

Every form needs a signed-in member and its CSRF token. Without a member, `AccessDeniedException` sends the reader to
the firewall's sign-in. The member is the identifier of the signed-in user (`getUserIdentifier()`), which must be the
stable identifier the groups keep, never an email address: an email address stops the page with a `LogicException`.

## Answers

| Case | Answer |
|---|---|
| A form saved, a membership changed | `303` to the page of the group. |
| A form refused: a field breaks its rule, the slug is taken or reserved, the form expired | `422`: the form again, with what was typed and, under each refused field, the rule it breaks. |
| A permission refused: creating without the level, changing a group without being its organizer, approving without managing the members | `403`: a page of its own that says who may act and what to do; for the creation, the reason the creation policy gave. |
| A change the membership does not allow: joining twice, joining a group on invitation only, the last organizer leaving, approving no request | `409`: the page of the group with the reason. |
| A join, leave or approve whose CSRF token does not match | `403` (`AccessDeniedHttpException`). |

Each answer is `Cache-Control: no-store`: the page carries the reader's role and tokens. The messages are those of the
`phil_groups` domain, in English and French.

## The form

| Field | Rule |
|---|---|
| `name` | 1 to 120 characters on one line. |
| `slug` | 1 to 64 lowercase letters, digits or hyphens, neither first nor last a hyphen; not `new`; no other group's. |
| `description` | At most 10,000 bytes, without control characters but line breaks and tabs. |
| `visibility` | `public`, `unlisted`, `private` or `secret`. |
| `join_policy` | `open`, `request` or `invitation`. |

A text over its limit is refused whole, never shortened into one that passes; the page shows back at most 10,001
bytes of it.

## Layout

The pages extend `phil_groups.pages.layout`, `@PhilGroups/layout.html.twig` by default: a layout of the application
defines the `title` and `content` blocks. The templates `page.html.twig`, `form.html.twig` and `refused.html.twig` are
overridden like the others, in `templates/bundles/PhilGroupsBundle/`.
