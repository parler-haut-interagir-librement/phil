# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Keep the templates elsewhere | Alias `Phil\ContentTemplates\Contract\TemplateStoreInterface` to your own service. |
| Decide who may pick a template | Write a voter for `PHIL_CONTENT_TEMPLATES_CHOOSE` on a `Phil\ContentTemplates\Scope`. |
| Use the template picked | Name your route in `chooser.use_route`; it receives `template`, `purpose`, `type` and `id`. |
| Change the look of the page | Name your layout in `chooser.layout`, or override the templates in `templates/bundles/PhilContentTemplatesBundle/`. |
| Change its texts | Override the domain `phil_content_templates` in your translations. |
