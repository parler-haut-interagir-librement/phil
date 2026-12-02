<!-- phil-dev source-sha256=d8dda33c3a81849c3289130cb8419d4cde828df110e9990037b7c7d7b8d300e3 -->
# Installation

```sh
composer require phil/measurement-bundle
```

```php
// config/bundles.php
return [
    // ...
    Phil\MeasurementBundle\PhilMeasurementBundle::class => ['all' => true],
];
```

Le bundle exige PHP 8.5 ou une version plus récente avec l'extension `intl`, Symfony 8.2 ou une version plus récente,
et `phil/measurement`, que Composer installe avec lui. Sans configuration, il enregistre les unités que déclare la
bibliothèque et aucun canal.

Le type de formulaire et les contraintes ont besoin de `symfony/form` et de `symfony/validator`, que le bundle exige.
Les filtres Twig sont enregistrés quand `twig/twig` est installé, et le type de colonne quand `doctrine/dbal` l'est. Les
filtres suivent la locale du `LocaleSwitcher` de `symfony/translation`, par `symfony/translation-contracts`, que le
bundle exige tous deux : le `LocaleSwitcher` rend sa locale à la page après une sous-requête.
