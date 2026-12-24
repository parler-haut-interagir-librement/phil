# Installation

```sh
composer require phil/timeline-bundle
```

Symfony Flex registers the bundle and copies `config/packages/phil_timeline.yaml`, its options commented. Without Flex,
register it in `config/bundles.php`:

```php
Phil\TimelineBundle\PhilTimelineBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later with `ext-intl`, `ext-mbstring` and `ext-uri`, and Symfony 8.2 or later.

## Optional packages

| Package | For |
|---|---|
| `twig/twig` 3.32.1 or later | The functions `timeline()`, `timeline_view()`, `timeline_span()`, `timeline_text()`, the filter `timeline_date`, and those of the chronicle view |
| `symfony/translation` | The texts and the dates of the templates in the locale of the request; without it, the bundle's own English and French texts |
| `doctrine/dbal` 4 | The store `doctrine` of the entries written by hand |
| `doctrine/orm` 3 | The table of that store added to the schema the ORM generates, so that a migration creates it |

## The table of the entries

With the store `doctrine` and Doctrine ORM, the table `phil_timeline_entry` joins the schema the ORM compares with the
database: `doctrine:migrations:diff` writes the migration that creates it. Without the ORM, create it from
`TimelineTables::configure()`, which adds it to a DBAL schema.

## The style sheet

The templates write the `data-slot` of the timeline of the PHIL UX kit, `timeline`, `timeline-item`, `timeline-date` and
`timeline-content`, which the style sheet of `phil/ux-css` draws from its version 0.9. Without it, a timeline is an
ordered list.
