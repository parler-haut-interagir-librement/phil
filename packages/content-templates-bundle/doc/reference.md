# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Phil\ContentTemplatesBundle\PhilContentTemplatesBundle` | The bundle: its configuration `phil_content_templates` and its services. |
| `Phil\ContentTemplatesBundle\Infrastructure\Doctrine\DbalTemplateStore` | The templates and their defaults in Doctrine DBAL. |
| `Phil\ContentTemplatesBundle\Infrastructure\Doctrine\ContentTemplateTables` | The two tables, added to a schema. |
| `Phil\ContentTemplatesBundle\Infrastructure\Doctrine\ContentTemplatesSchemaListener` | Adds the tables to the schema the ORM generates for their connection. |
| `Phil\ContentTemplatesBundle\Infrastructure\Doctrine\TemplateRow` | A template as a row of the templates table, and back. |
| `Phil\ContentTemplatesBundle\Infrastructure\Http\ChooseController` | The page that picks a template; its routes and the attribute `PHIL_CONTENT_TEMPLATES_CHOOSE`. |
| `Phil\ContentTemplatesBundle\Infrastructure\Http\Pages` | Renders the bundle's templates with their layout. |
| `Phil\ContentTemplatesBundle\Integration\Helpdesk\TemplateCannedReplies` | The canned replies of `phil/helpdesk-bundle`, drawn from the support replies of a queue. |
| `Phil\ContentTemplatesBundle\Integration\Moderation\TemplateModerationReplies` | The explanations of `phil/moderation-bundle`, written from the moderation replies of a role. |

| Service | What it is |
|---|---|
| `Phil\ContentTemplates\TemplateLibrary` | The library, public. |
| `Phil\ContentTemplates\TemplateRenderer` | The renderer, on the `clock` service, public. |
| `Phil\ContentTemplates\Contract\TemplateStoreInterface` | The store, public: `DbalTemplateStore` or `InMemoryTemplateStore`. |
| `Phil\ContentTemplatesBundle\Integration\Helpdesk\TemplateCannedReplies` | Public, when `phil/helpdesk-bundle` is registered. |
| `Phil\ContentTemplatesBundle\Integration\Moderation\TemplateModerationReplies` | Public, on the `CurrentModerator` of the moderation, when `phil/moderation-bundle` is registered. |
