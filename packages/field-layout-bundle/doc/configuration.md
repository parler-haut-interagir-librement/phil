# Configuration

The bundle's configuration lives under `phil_field_layout`:

```yaml
# config/packages/phil_field_layout.yaml
phil_field_layout:
    layouts:
        course: '%kernel.project_dir%/config/field_layouts/course.yaml'
        session: { file: '%kernel.project_dir%/config/field_layouts/session.json' }
        learner: { class: App\Form\LearnerLayout, context: [is_staff] }
    permissions:
        is_staff: ROLE_ADMIN
    cache: cache.system
    max_definition_bytes: 1048576
```

| Option | Default | What it does |
|---|---|---|
| `layouts` | `{}` | The layouts of the configuration, by name. A text, or `file`, is a YAML (`.yaml`, `.yml`) or JSON (`.json`) file whose definition declares its own context; `class` is a class declaring the layout by `#[LayoutTab]` and `#[Place]`, with the context variables of its conditions in `context`. A name is a lowercase letter, then up to 63 lowercase letters, digits, `_`, `-` or `.`. |
| `permissions` | `{}` | Context variables granted by Symfony Security, by name: true when the attribute is granted to the person, false otherwise and without Security. |
| `cache` | `cache.system` | The cache pool that keeps the decoded definitions of the files between requests, under their path, size and modification time; `null`, or a pool the application lacks, reads each file once per request. |
| `max_definition_bytes` | `1048576` | The largest file of a definition read, from 64 bytes to 64 000 000. |

See [Layouts](layouts.md) for the definitions and [Context](context.md) for the context variables.
