<!-- phil-dev source-sha256=b3f430f99421a8d546329244421e25bbdad78567de01161b47275450b95668ae -->
# Installation

```sh
composer require phil/field-layout-bundle
```

Enregistrez ensuite le bundle dans `config/bundles.php` :

```php
Phil\FieldLayoutBundle\PhilFieldLayoutBundle::class => ['all' => true],
```

Le paquet exige PHP 8.5 ou une version plus récente, et Symfony 8.2 ou une version plus récente. Il requiert
`phil/field-layout` et `phil/form-logic`, et les composants Symfony sur lesquels il s'appuie : Form, OptionsResolver,
Security Core, Yaml et les contrats du cache. Avec TwigBundle, le bundle ajoute son thème de formulaire à
`twig.form_themes` ; avec la Console, il enregistre `phil:field-layout:lint`.

## Les contrôleurs Stimulus

Le serveur juge seul chaque soumission. Dans le navigateur, deux contrôleurs rejouent les mêmes conditions à mesure que
le formulaire se remplit : le contrôleur de logique de `phil/form-logic` montre et cache les placements et calcule
lesquels sont modifiables, et le contrôleur de verrouillage de ce bundle verrouille ceux en lecture seule. Avec
AssetMapper et StimulusBundle, l'application associe les deux répertoires et active les deux contrôleurs :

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

Le second bloc va dans `assets/controllers.json`. Les contrôleurs se nomment alors `phil--form-logic--logic` et
`phil--field-layout-bundle--lock`, les noms que le formulaire écrit sur son élément ; voir [JavaScript](javascript.md).
