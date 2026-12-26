# Configuration

Every option, with its default:

```yaml
# config/packages/phil_spaces.yaml
phil_spaces:
    store: doctrine
    entity_manager: default
    modules: []
    pages:
        enabled: true
        layout: '@PhilSpaces/layout.html.twig'
        translation_domain: messages
```

| Option | Default | What it does |
|---|---|---|
| `store` | `doctrine` | Where the choices of the spaces are kept: `doctrine`, or `memory` for tests. |
| `entity_manager` | `default` | The Doctrine entity manager of the table. |
| `modules` | `[]` | Modules declared here, before those declared as services. |
| `pages.enabled` | `true` | Registers the pages, when TwigBundle, SecurityBundle and, for the default layout, PhilUxKitBundle are there. |
| `pages.layout` | `@PhilSpaces/layout.html.twig` | The Twig layout the pages extend, that of phil/ux-kit-bundle by default; it defines the blocks `title` and `content`. |
| `pages.translation_domain` | `messages` | The domain of the labels of your modules, settings, permissions and roles. |

## A module

```yaml
phil_spaces:
    modules:
        - name: forum
          label: Forum
          kinds: [group, course]
          requires: []
          permissions:
              forum.read: [member, organizer]
              forum.post: [member, organizer]
          settings:
              posts_per_page: { type: integer, default: 20, min: 5, max: 100 }
              open: { type: boolean, default: true }
              welcome: { type: text, default: '', max_length: 2000 }
              sort: { type: choice, default: newest, choices: [newest, oldest] }
          tab: { route: app_group_forum, label: Forum, after: [meetings] }
```

Only `name` and `label` are required. A wrong definition stops the build of the container. What concerns all the modules
together — a dependency missing, a cycle, a name declared twice — is refused the first time the registry is used.
