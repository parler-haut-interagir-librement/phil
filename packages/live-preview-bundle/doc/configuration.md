# Configuration

The bundle's configuration lives under `phil_live_preview`:

```yaml
# config/packages/phil_live_preview.yaml
phil_live_preview:
    attribute: EDIT
    debounce: 400
    devices:
        phone: { width: 390, height: 844 }
        wide: { label: 'Wide screen', width: 1920, height: 1080 }
    checks:
        accessibility: true
        title: { min: 10, max: 60 }
```

| Option | Default | What it does |
|---|---|---|
| `enabled` | `true` | Registers the bundle's services; `false` registers none, and a template that calls a Twig function of the bundle then fails. |
| `attribute` | `EDIT` | The attribute your voters are asked for: whoever has it on a content may preview it. |
| `debounce` | `400` | How long the panel waits after the last change, in milliseconds, from 100 to 10000. |
| `max_bytes` | `1048576` | How much input a preview reads, in bytes, from 1024 to 16777216. |
| `max_fields` | `2000` | How many fields a preview reads, up to 10000. |
| `devices` | `phone`, `tablet`, `desktop` | The sizes offered besides the full width, by name; yours replace them all. |
| `devices.*.label` | `null` | What the panel calls the size; without it, its name, translated for the three default ones. |
| `devices.*.width`, `devices.*.height` | required | The size in CSS pixels, from 120 to 7680. |
| `checks.accessibility` | `true` when installed | Lists what `phil/accessibility-check` finds in the page. |
| `checks.title.enabled` | `true` | Checks the `title` of the page. |
| `checks.title.min`, `checks.title.max` | `10`, `60` | The length expected of the title, in characters, `min` being at most `max`. |

The default sizes are 390 × 844 for `phone`, 820 × 1180 for `tablet` and 1280 × 800 for `desktop`.

## Who may preview

The right to preview is the right to edit: the bundle asks your voters for `attribute`, `EDIT` by default, on the
content that `PreviewTarget::subject()` returns. When no voter answers, the preview is refused. Write there the name
your voters give this right, if it is not `EDIT`. A new content is asked about too: your voter receives an object that
is not saved and has no author yet.

To let those who may read a content preview it too, ask for that right instead:

```yaml
# config/packages/phil_live_preview.yaml
phil_live_preview:
    attribute: VIEW
```

A person who may read a content but not edit it can then see it rendered by your site with input of their own, which
is never saved.
