# Installation

```sh
composer require phil/translation-ui
```

The package needs PHP 8.5 or later with `ext-dom`, `ext-intl`, `ext-libxml` and `ext-mbstring`,
`phil/translation-bundle` 0.3.1 with its tables, and Twig. The pages also need `symfony/twig-bundle`,
`symfony/ux-twig-component`, Symfony's security, and the recipes of `phil/ux-kit-bundle`, which this package requires. It
adds no table of its own.

It is a library, not a bundle: the application imports its files. The Flex recipe writes
`config/packages/phil_translation_ui.yaml` and `config/routes/phil_translation_ui.yaml`, all commented, to uncomment once
your `TranslationPolicy` is written. They hold what the sections below show.

## Services and routes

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

| Parameter | Role |
|---|---|
| `languages` | The languages to translate into, required |
| `domains` | The domains of messages translated here; none by default |
| `source_locale` | The language the messages are written in; by default, the default language of the application |
| `directory` | Where the catalogue files are written; by default, the one of the translator |
| `layout` | The template the pages extend, with the blocks `title` and `content` |

`TeamTranslationPolicy` stands for the `TranslationPolicy` of your application: it says who translates and who
approves, content by content and language by language.

```yaml
# config/packages/phil_translation.yaml
phil_translation:
    sources: Phil\TranslationUi\Application\SiteDocuments
    policy: App\Translation\TeamTranslationPolicy
    variants: ['fr-CA']
```

With `sources`, the screen of `phil/translation-bundle` opens the same contents.

```yaml
# config/routes/phil_translation_ui.yaml
phil_translation_ui:
    resource: '../../vendor/phil/translation-ui/config/routes.php'
    prefix: /admin/translations
```

Put the prefix behind the firewall. Each page then asks the policy for each content.

## Twig, translations and styles

The pages are drawn with components of the PHIL UX kit, which the application installs in its own `templates/`:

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

The buttons, fields and tables take the styles of those recipes. The layout of the application loads the style sheet of
the rest:

```twig
<link rel="stylesheet" href="{{ asset('@phil/translation-ui-styles/translation-ui.css') }}">
```

The package has no script. Its forms are checked as those of `phil/translation-bundle`, whose Stimulus controller adds
a token when it is enabled.
