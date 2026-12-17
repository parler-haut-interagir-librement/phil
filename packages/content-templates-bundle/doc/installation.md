# Installation

```sh
composer require phil/content-templates-bundle
```

Then register the bundle in `config/bundles.php`:

```php
Phil\ContentTemplatesBundle\PhilContentTemplatesBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later, Symfony 8.2 or later and Doctrine DBAL 4.6.

## The tables

With the store `doctrine`, the bundle adds its two tables to the schema the ORM generates for its connection:
`doctrine:migrations:diff` writes the migration that creates them.

| Table | Holds |
|---|---|
| `phil_content_templates` | One row per template: its identifier, purpose, scope, label, format and description, and its bodies, fields, guiding questions and variables as JSON. |
| `phil_content_template_defaults` | The default template of each purpose and scope. |

A template read from its row is checked whole again by `Template::of()`: a rule tightened since it was saved reaches
it, and an `InvalidSyntax` or `InvalidTemplate` says which. On MySQL and MariaDB the identifiers and keys are stored with
the `utf8mb4_bin` collation, so they compare byte by byte, as on PostgreSQL and SQLite.

## The routes

The page that picks a template is enabled by `chooser`, and its routes are imported under a prefix, behind the
application's firewall:

```yaml
# config/routes/phil_content_templates.yaml
phil_content_templates:
    resource: '@PhilContentTemplatesBundle/config/routes.php'
    prefix: /templates
```
