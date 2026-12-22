# Configuration

The bundle's configuration lives under `phil_groups`:

```yaml
# config/packages/phil_groups.yaml
phil_groups:
    store: doctrine
    entity_manager: default
    spaces: Phil\Spaces\Spaces
    creation:
        policy: ~
        privilege: create_group
        trust_levels: Phil\TrustLevels\TrustLevels
    default_modules: [meetings]
    pages:
        enabled: true
        layout: '@PhilGroups/layout.html.twig'
```

| Option | Default | What it does |
|---|---|---|
| `enabled` | `true` | Registers the bundle's services; `false` registers none. |
| `store` | `doctrine` | Where groups, memberships, meetings and attendance are kept: `doctrine`, or `memory` for tests. |
| `entity_manager` | `default` | The Doctrine entity manager of the tables. |
| `spaces` | `Phil\Spaces\Spaces` | The `Spaces` service that holds the modules of each group. |
| `creation.policy` | `null` | A service implementing `GroupCreationPolicyInterface` that decides who creates a group; it replaces the two options below. |
| `creation.privilege` | `create_group` | The privilege of the trust ladder that opens the creation of a group; `null` lets every member create groups. |
| `creation.trust_levels` | `Phil\TrustLevels\TrustLevels` | The `TrustLevels` service the privilege is asked of. |
| `pages.enabled` | `true` | Serves the [pages](pages.md) when TwigBundle and SecurityBundle are registered; `false` serves none. |
| `pages.layout` | `@PhilGroups/layout.html.twig` | The Twig layout the pages extend; it defines the `title` and `content` blocks. |
| `default_modules` | `[]` | The modules of the space registry each new group enables, in that order. Each must be in the registry and apply to the kind `group`. |

A privilege and a module are a lowercase letter followed by up to 63 lowercase letters, digits or `_`.

The events go to the service `event_dispatcher` when the application has one, and nowhere otherwise.
