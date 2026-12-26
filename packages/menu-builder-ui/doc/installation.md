# Installation

```sh
composer require phil/menu-builder-ui
```

The package needs PHP 8.5 or later with `ext-intl` and `ext-mbstring`, `phil/menu-bundle` 0.1.5, Doctrine ORM and Twig.
The pages also need `symfony/twig-bridge` and `symfony/translation`, Symfony's security, and its CSRF protection with a
session.

It is a library, not a bundle: the application imports its files.

## Services and routes

```yaml
# config/services.yaml
imports:
    - { resource: '../vendor/phil/menu-builder-ui/config/services.php' }

parameters:
    # Only what differs. These are the defaults, but for the languages.
    phil_menu_builder_ui.locales: ['en', 'fr']
    phil_menu_builder_ui.attribute: ROLE_ADMIN
    phil_menu_builder_ui.choices: 50
    phil_menu_builder_ui.layout: '@PhilMenuBuilderUi/layout.html.twig'
```

| Parameter | Role |
|---|---|
| `locales` | The languages of the labels. The first is required and stands for a missing one. By default, the default language of the application |
| `attribute` | The role, or the attribute of a voter, asked on each menu |
| `choices` | How many destinations are listed at once; a search finds the others |
| `layout` | The template the pages extend, with the blocks `title` and `content` |

```yaml
# config/routes/phil_menu_builder_ui.yaml
phil_menu_builder_ui:
    resource: '../../vendor/phil/menu-builder-ui/config/routes.php'
    prefix: /admin/menus
```

Put the prefix behind the firewall. The pages then ask the attribute for each menu: see [Editing](editing.md).

Leave `phil_menu_builder_ui` out of `framework.csrf_protection.stateless_token_ids`: the forms send the token kept in the
session, which works without JavaScript.

## Doctrine, Twig and translations

```yaml
# config/packages/doctrine.yaml
doctrine:
    orm:
        mappings:
            PhilMenuBuilderUi:
                type: attribute
                is_bundle: false
                dir: '%kernel.project_dir%/vendor/phil/menu-builder-ui/src/Domain/Model'
                prefix: 'Phil\MenuBuilderUi\Domain\Model'

# config/packages/twig.yaml
twig:
    paths:
        '%kernel.project_dir%/vendor/phil/menu-builder-ui/templates': PhilMenuBuilderUi

# config/packages/translation.yaml
framework:
    translator:
        paths: ['%kernel.project_dir%/vendor/phil/menu-builder-ui/translations']
```

A migration then creates the table: see [Storage](storage.md).

## Scripts and styles

With AssetMapper and StimulusBundle:

```yaml
# config/packages/asset_mapper.yaml
framework:
    asset_mapper:
        paths:
            assets/: ~
            vendor/phil/menu-builder-ui/assets/src: '@phil/menu-builder-ui'
            vendor/phil/menu-builder-ui/assets/styles: '@phil/menu-builder-ui-styles'
```

```json
{
    "controllers": {
        "@phil/menu-builder-ui": {
            "editor": { "enabled": true, "fetch": "lazy" }
        }
    }
}
```

The second block goes in `assets/controllers.json`. The layout of the application loads its import map and the style
sheet:

```twig
<link rel="stylesheet" href="{{ asset('@phil/menu-builder-ui-styles/menu-builder-ui.css') }}">
```

The style sheet is needed without JavaScript too: it indents the entries by level. Neither it nor the script needs an
inline style or an inline script in the Content Security Policy.
