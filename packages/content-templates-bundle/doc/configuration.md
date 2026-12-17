# Configuration

The bundle's configuration lives under `phil_content_templates`:

```yaml
# config/packages/phil_content_templates.yaml
phil_content_templates:
    enabled: true
    store: doctrine
    connection: default
    chooser:
        enabled: true
        layout: 'base.html.twig'
        use_route: app_page_new
        timezone: America/Toronto
    replies:
        timezone: America/Toronto
```

| Option | Default | What it does |
|---|---|---|
| `enabled` | `true` | Registers the bundle's services; `false` registers none. |
| `store` | `doctrine` | Where the templates and their defaults are kept: `doctrine`, in two tables of Doctrine DBAL, or `memory`, for tests. |
| `connection` | `default` | The Doctrine DBAL connection of the tables, whose schema the bundle adds them to. |
| `chooser.enabled` | `false` | Registers the page that picks a template. |
| `chooser.layout` | `@PhilContentTemplates/layout.html.twig` | The template the page extends, which defines the blocks `title` and `content_templates`. |
| `chooser.use_route` | none | The application's route that uses the template picked; it receives `template`, `purpose`, `type` and `id`. None shows no link. |
| `chooser.timezone` | `UTC` | The timezone of `{{ today }}` and `{{ now }}` in a preview. |
| `replies.timezone` | `UTC` | The timezone of `{{ today }}` and `{{ now }}` in a help-desk or moderation reply. |

The services are `Phil\ContentTemplates\TemplateLibrary`, `Phil\ContentTemplates\TemplateRenderer`, on the `clock`
service, and `Phil\ContentTemplates\Contract\TemplateStoreInterface`, an alias of `DbalTemplateStore` or of
`InMemoryTemplateStore`; all three are public. When `phil/helpdesk-bundle` is registered,
`Phil\ContentTemplatesBundle\Integration\Helpdesk\TemplateCannedReplies` is too; when `phil/moderation-bundle` is,
`Phil\ContentTemplatesBundle\Integration\Moderation\TemplateModerationReplies`. Both are public: see
[Help-desk and moderation replies](replies.md).
