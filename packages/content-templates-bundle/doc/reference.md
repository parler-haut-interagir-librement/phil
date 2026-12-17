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

| Service | What it is |
|---|---|
| `Phil\ContentTemplates\TemplateLibrary` | The library, public. |
| `Phil\ContentTemplates\TemplateRenderer` | The renderer, on the `clock` service, public. |
| `Phil\ContentTemplates\Contract\TemplateStoreInterface` | The store, public: `DbalTemplateStore` or `InMemoryTemplateStore`. |
