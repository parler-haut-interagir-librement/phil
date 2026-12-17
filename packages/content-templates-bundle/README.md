# phil/content-templates-bundle

**Content templates and canned replies for Symfony: kept in Doctrine DBAL, picked side by side with a preview of
each, filled by the library's closed syntax.**

phil/content-templates-bundle puts `phil/content-templates` into a Symfony application: the templates and the default
template of each container are kept in two tables of Doctrine DBAL, `TemplateLibrary` and `TemplateRenderer` are
services, and a page lists the templates offered for a purpose in a container — the new pages of a book, the canned
replies of a help-desk queue — side by side with the preview of the one selected, its fields with their prompts and its
guiding questions. Who may pick there is the application's voter; using the template picked is the application's own
page, which the bundle links to.

The library alone suits an application without Symfony. Editing templates in a page, and the help-desk and moderation
adapters, are not part of this version.

## Status

| Part | State |
|---|---|
| `PhilContentTemplatesBundle` and its configuration `phil_content_templates` | Implemented and tested |
| `TemplateLibrary` and `TemplateRenderer` as services, on the clock of the application | Implemented and tested |
| The store in Doctrine DBAL, its two tables added to the schema of their connection; a store in memory for tests | Implemented and tested |
| The page that picks a template, side by side with its preview, behind the voter's `PHIL_CONTENT_TEMPLATES_CHOOSE` | Implemented and tested |
| An editor of templates, the help-desk and moderation adapters | Not written |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, the tables and the routes. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Picking a template](doc/pages.md) | The page that picks a template, its access, its preview, and the link to the application's page. |
| [Extension points](doc/extension-points.md) | The services to replace, the templates to override, and when they are stable. |
| [Testing](doc/testing.md) | The bundle's tests, and how to test code that uses the templates. |
| [Reference](doc/reference.md) | Every class and service of the bundle. |

## Quick start

```php
// config/bundles.php
Phil\ContentTemplatesBundle\PhilContentTemplatesBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_content_templates.yaml
phil_content_templates:
    chooser:
        enabled: true
        use_route: app_page_new
```

```yaml
# config/routes/phil_content_templates.yaml
phil_content_templates:
    resource: '@PhilContentTemplatesBundle/config/routes.php'
    prefix: /templates
```

```php
// TemplateStoreInterface, the store in Doctrine DBAL, and TemplateLibrary, both services
$store->save(Template::of('chapter', 'Chapter', Purpose::Content, "# {{ title }}\n", [Field::text('title', 'Title')], Scope::container('book', '42')));
$library->offered(Purpose::Content, Scope::container('book', '42'));  // [chapter, then the global templates]
```

The page `/templates/content/book/42` then lists them side by side.

## Requirements

PHP 8.5 or later, Symfony 8.2 or later and Doctrine DBAL 4.6; the page needs Twig and the security component, and the
schema listener Doctrine ORM.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
