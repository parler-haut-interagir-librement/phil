# Configuration

The bundle's configuration lives under `phil_profiles`:

```yaml
# config/packages/phil_profiles.yaml
phil_profiles:
    store: doctrine
    entity_manager: default
    name_history: 20
    fields:
        city: { type: line, max_length: 80, filterable: true }
        website: { type: url, default_audience: public }
        level: { type: choice, choices: [beginner, expert], filterable: true }
        about_work: { type: text, max_length: 2000 }
    access: ~
    user_blocks: Phil\UserBlocks\UserBlocks
    link_verification:
        enabled: true
        checker: ~
        http_client: http_client
        user_agent: 'profiles-bundle link verification'
```

| Option | Default | What it does |
|---|---|---|
| `enabled` | `true` | Registers the bundle's services; `false` registers none. |
| `store` | `doctrine` | Where the profiles are kept: `doctrine`, or `memory` for tests. |
| `entity_manager` | `default` | The Doctrine entity manager of the tables. |
| `name_history` | `20` | The names a member left that the history keeps for the moderators, from 1 to 100. |
| `fields` | `{}` | The fields every profile offers, by name, in the order of the page; fifty at most. |
| `fields.*.type` | `line` | `line`, `text`, `url` or `choice`. |
| `fields.*.max_length` | `120` | The longest value: characters for a line, bytes for a text, up to 255 for a line and 5,000 for a text. An address holds 255 characters at most whatever this says; a choice ignores it. |
| `fields.*.choices` | `[]` | The values of a choice, each a lowercase name, 100 at most; a choice lists one at least. |
| `fields.*.filterable` | `false` | Whether the directory filters on the field; a line or a choice only. |
| `fields.*.default_audience` | `members` | Who sees a value its member gives no audience: `public`, `members` or `only_me`. |
| `access` | `null` | A service implementing `ProfileAccessInterface` that keeps a profile from a viewer beyond its audience; it replaces `user_blocks`. |
| `user_blocks` | `null` | A `Phil\UserBlocks\UserBlocks` service whose blocks keep a profile from the members blocked; without it and without `access`, no profile is kept beyond its audience. |
| `link_verification.enabled` | `false` | Registers `LinkVerifier`. |
| `link_verification.checker` | `null` | A service implementing `LinkCheckerInterface`; the HTTP checker of the bundle when null. |
| `link_verification.http_client` | `http_client` | The HTTP client the bundle's checker wraps in `NoPrivateNetworkHttpClient`. |
| `link_verification.user_agent` | `profiles-bundle link verification` | The `User-Agent` of the fetches. |

A field name, like a choice, is a lowercase letter followed by up to 63 lowercase letters, digits or `_`.

The events go to the service `event_dispatcher` when the application has one, and nowhere otherwise.
