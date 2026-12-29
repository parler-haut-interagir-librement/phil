<!-- phil-dev source-sha256=14d4da3fd702afac0ed43e83aa1b6c05db7b359c0324476b505d91186034db21 -->
# Installation

```sh
composer require phil/translation-ui
```

Le paquet exige PHP 8.5 ou une version plus récente avec `ext-dom`, `ext-intl`, `ext-libxml` et `ext-mbstring`,
`phil/translation-bundle` 0.3.1 avec ses tables, et Twig. Les pages demandent aussi `symfony/twig-bundle`,
`symfony/ux-twig-component`, la sécurité de Symfony, et les recettes de `phil/ux-kit-bundle`, que ce paquet exige. Il
n'ajoute aucune table.

C'est une bibliothèque, pas un bundle : l'application importe ses fichiers. La recette Flex écrit
`config/packages/phil_translation_ui.yaml` et `config/routes/phil_translation_ui.yaml`, entièrement en commentaire, à
activer une fois votre `TranslationPolicy` écrite. Ils contiennent ce que montrent les sections ci-dessous.

## Services et routes

```yaml
# config/services.yaml
imports:
    - { resource: '../vendor/phil/translation-ui/config/services.php' }
    # Only to translate from the pages of the site.
    - { resource: '../vendor/phil/translation-ui/config/page_mode.php' }

parameters:
    phil_translation_ui.languages: ['fr', 'fr-CA']
    phil_translation_ui.domains: ['messages']

services:
    Phil\TranslationBundle\Application\TranslationPolicy: '@App\Translation\TeamTranslationPolicy'
```

| Paramètre | Rôle |
|---|---|
| `languages` | Les langues vers lesquelles traduire, obligatoire |
| `domains` | Les domaines de messages traduits ici ; aucun par défaut |
| `source_locale` | La langue où les messages sont écrits ; par défaut, celle de l'application |
| `directory` | Où les fichiers des catalogues sont écrits ; par défaut, le dossier du traducteur |
| `layout` | Le gabarit que les pages étendent, avec les blocs `title` et `content` |

`TeamTranslationPolicy` représente la `TranslationPolicy` de votre application : elle dit qui traduit et qui approuve,
contenu par contenu et langue par langue.

```yaml
# config/packages/phil_translation.yaml
phil_translation:
    sources: Phil\TranslationUi\Application\SiteDocuments
    policy: App\Translation\TeamTranslationPolicy
    variants: ['fr-CA']
```

Avec `sources`, l'écran de `phil/translation-bundle` ouvre les mêmes contenus.

```yaml
# config/routes/phil_translation_ui.yaml
phil_translation_ui:
    resource: '../../vendor/phil/translation-ui/config/routes.php'
    prefix: /admin/translations
```

Placez le préfixe derrière le pare-feu. Chaque page demande ensuite le droit pour chaque contenu.

## Twig, traductions et styles

Les pages sont dessinées avec des composants du kit UX de PHIL, que l'application installe dans ses propres
`templates/` :

```sh
php bin/console ux:install alert --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
php bin/console ux:install badge --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
php bin/console ux:install button --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
php bin/console ux:install checkbox --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
php bin/console ux:install field --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
php bin/console ux:install pagination --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
php bin/console ux:install table --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
php bin/console ux:install textarea --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
```

```yaml
# config/packages/twig.yaml
twig:
    paths:
        '%kernel.project_dir%/vendor/phil/translation-ui/templates': PhilTranslationUi

# config/packages/translation.yaml
framework:
    translator:
        paths: ['%kernel.project_dir%/vendor/phil/translation-ui/translations']

# config/packages/asset_mapper.yaml
framework:
    asset_mapper:
        paths:
            assets/: ''
            vendor/phil/translation-ui/assets/styles: '@phil/translation-ui-styles'
```

Les boutons, les champs et les tableaux prennent les styles de ces recettes. Le gabarit de l'application charge la
feuille de style du reste :

```twig
<link rel="stylesheet" href="{{ asset('@phil/translation-ui-styles/translation-ui.css') }}">
```

Le paquet n'a aucun script. Ses formulaires sont vérifiés comme ceux de `phil/translation-bundle`, dont le contrôleur
Stimulus ajoute un jeton quand il est activé.
