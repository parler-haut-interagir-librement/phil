# Configuration

The bundle's configuration lives under `phil_user_lists`:

```yaml
# config/packages/phil_user_lists.yaml
phil_user_lists:
    store: doctrine
    connection: default
    table: phil_user_list
    membership:
        rules: [default]
        followed_members: null
        policy: null
    pages:
        enabled: true
        layout: 'base.html.twig'
        current_member: null
        directory: App\Lists\Members
        feed: App\Lists\PostsOfLists
        per_page: 50
    privacy: true
```

| Option | Default | What it does |
|---|---|---|
| `enabled` | `true` | Registers the bundle's services; `false` registers none. |
| `store` | `doctrine` | Where the lists are kept: `doctrine`, or `memory` for tests. |
| `connection` | `default` | The Doctrine DBAL connection of the tables. |
| `table` | `phil_user_list` | The table of the lists; the others take its name followed by `_member` and `_owner`. Up to 40 lowercase letters, digits or `_`, not starting with a digit. |
| `membership.rules` | `[default]` | What a new member must pass, every rule: `default` (`not_blocked` when phil/user-blocks-bundle is installed, nothing otherwise), `not_blocked` (nobody who blocks the owner or whom the owner blocks; a mute or an ignore refuses nothing), `followed` (only the members the owner follows). Anyone when empty. |
| `membership.followed_members` | `null` | The service, a `FollowedMembersInterface`, that the rule `followed` reads; the rule stops the build without it. |
| `membership.policy` | `null` | A service of the application, a `MembershipPolicyInterface`, that replaces the rules. |
| `pages.enabled` | `false` | Registers [the pages](pages.md); their routes are imported apart. |
| `pages.layout` | `@PhilUserLists/layout.html.twig` | The template the pages extend, filling its blocks `title` and `main`. |
| `pages.current_member` | `null` | The service, a `CurrentMemberInterface`, that names the signed-in member; when null, the user identifier of the security token. |
| `pages.directory` | `null` | The service, a `MemberDirectoryInterface`, that gives the names and the profiles; when null, the pages show identifiers. |
| `pages.feed` | `null` | The service, a `ListFeedInterface`, that reads what the members of a list published; when null, a list has no feed. |
| `pages.per_page` | `50` | How many members, or items of a feed, a page shows: 1 to 200. |
| `privacy` | `true` | Answers the export and the erasure of phil/privacy-bundle, when installed, for the Doctrine store. |

A wrong value stops the build of the container with what to change.
