<!-- phil-dev source-sha256=50f2610a71f3053f689c2f1ab3b74ab97fcc4c53cc0803ce76a48165a8cc5fd7 -->
# Installation

```sh
composer require phil/menu-builder-ui
```

Le paquet exige PHP 8.5 ou une version plus récente avec `ext-intl` et `ext-mbstring`, `phil/menu-bundle` 0.1.5,
Doctrine ORM et Twig. Les pages demandent aussi `symfony/twig-bridge` et `symfony/translation`, la sécurité de Symfony,
et sa protection CSRF avec une session.

C'est une bibliothèque, pas un bundle : l'application importe ses fichiers.

## Services et routes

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

| Paramètre | Rôle |
|---|---|
| `locales` | Les langues des libellés. La première est obligatoire et remplace un libellé manquant. Par défaut, la langue par défaut de l'application |
| `attribute` | Le rôle, ou l'attribut d'un voteur, demandé pour chaque menu |
| `choices` | Combien de destinations sont affichées à la fois ; une recherche trouve les autres |
| `layout` | Le gabarit que les pages étendent, avec les blocs `title` et `content` |

```yaml
# config/routes/phil_menu_builder_ui.yaml
phil_menu_builder_ui:
    resource: '../../vendor/phil/menu-builder-ui/config/routes.php'
    prefix: /admin/menus
```

Placez le préfixe derrière le pare-feu. Les pages demandent ensuite l'attribut pour chaque menu : voir
[Modifier un menu](editing.md).

Ne mettez pas `phil_menu_builder_ui` dans `framework.csrf_protection.stateless_token_ids` : les formulaires envoient le
jeton gardé dans la session, qui fonctionne sans JavaScript.

## Doctrine, Twig et traductions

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

Une migration crée ensuite la table : voir [Rangement](storage.md).

## Scripts et styles

Avec AssetMapper et StimulusBundle :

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

Le deuxième bloc va dans `assets/controllers.json`. Le gabarit de base de l'application charge sa carte d'importation et
la feuille de style :

```twig
<link rel="stylesheet" href="{{ asset('@phil/menu-builder-ui-styles/menu-builder-ui.css') }}">
```

La feuille de style sert aussi sans JavaScript : elle décale les éléments selon leur niveau. Ni elle ni le script ne
demandent un style ou un script en ligne dans la politique de sécurité du contenu.
