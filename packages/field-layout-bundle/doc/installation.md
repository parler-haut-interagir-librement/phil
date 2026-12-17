# Installation

```sh
composer require phil/field-layout-bundle
```

Then register the bundle in `config/bundles.php`:

```php
Phil\FieldLayoutBundle\PhilFieldLayoutBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later and Symfony 8.2.2 or later. It requires `phil/field-layout` and `phil/form-logic`,
and the Symfony components it builds on: Form, OptionsResolver, Security Core, Yaml and the cache contracts. With
TwigBundle, the bundle adds its form theme to `twig.form_themes`; with the Console, it registers
`phil:field-layout:lint`.

## The Stimulus controllers

The server judges every submission alone. In the browser, two controllers replay the same conditions as the form is
filled: the logic controller of `phil/form-logic` shows and hides the placements and computes which are editable, and
the lock controller of this bundle locks the read-only ones. With AssetMapper and StimulusBundle, the application maps
both directories and enables both controllers:

```yaml
# config/packages/asset_mapper.yaml
framework:
    asset_mapper:
        paths:
            assets/: ~
            vendor/phil/form-logic/assets/src: '@phil/form-logic'
            vendor/phil/field-layout-bundle/assets/src: '@phil/field-layout-bundle'
```

```json
{
    "controllers": {
        "@phil/form-logic": {
            "logic": { "enabled": true, "fetch": "eager" }
        },
        "@phil/field-layout-bundle": {
            "lock": { "enabled": true, "fetch": "eager" }
        }
    }
}
```

The second block goes in `assets/controllers.json`. The controllers are then named `phil--form-logic--logic` and
`phil--field-layout-bundle--lock`, the names the form writes on its element; see [JavaScript](javascript.md).
