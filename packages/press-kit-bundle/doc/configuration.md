# Configuration

The bundle's configuration lives under `phil_press_kit`:

```yaml
# config/packages/phil_press_kit.yaml
phil_press_kit:
    enabled: true
    store: doctrine
    connection: default
    table_prefix: phil_press_kit_
    template: '@PhilPressKit/page.html.twig'
    archive:
        max_bytes: 104857600
        headings:
            facts: Fiche
            contact: Relations de presse
```

| Option | Default | What it does |
|---|---|---|
| `enabled` | `true` | Registers the bundle's services; `false` registers none. |
| `store` | `doctrine` | Where the kits are kept: `doctrine`, or `memory` for tests. |
| `connection` | `default` | The Doctrine DBAL connection of the table. |
| `table_prefix` | `phil_press_kit_` | The prefix of the table, `<prefix>kit`: a lowercase letter then up to 39 lowercase letters, digits or `_`. |
| `template` | `@PhilPressKit/page.html.twig` | The template of the page of a kit, given the kit as `press_kit`; include `@PhilPressKit/kit.html.twig` in a layout of your own. |
| `archive.max_bytes` | `104857600` | The most bytes the files of the media of one archive may weigh together; past it, the archive answers an error. |
| `archive.headings` | `{}` | The headings of `press-kit.md`, by section — `facts`, `description`, `history`, `features`, `logos`, `team`, `quotes`, `awards`, `links`, `contact` —, in the language of the kits. |

A value the bundle cannot use — an unknown store, a prefix that is not one, an empty template, a size under 1 byte, a
heading of an unknown section — stops the building of the container.
