<!-- phil-dev source-sha256=840b365a3fae9b13f592b054977789a39cd5bf5f62acc8b29a038efc138a3bcb -->
# Installation

```sh
composer require phil/field-layout-bundle
```

Enregistrez ensuite le bundle dans `config/bundles.php` :

```php
Phil\FieldLayoutBundle\PhilFieldLayoutBundle::class => ['all' => true],
```

Le paquet exige PHP 8.5 ou une version plus récente, et Symfony 8.2.2 ou une version plus récente. Il requiert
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
