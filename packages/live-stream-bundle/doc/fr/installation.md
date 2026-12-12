<!-- phil-dev source-sha256=2c6b3937cac05af4fa73f4d3c04f654c476b9fff328e9a55fecdac1b5a3f7cc1 -->
# Installation

```sh
composer require phil/live-stream-bundle
```

La recette Flex enregistre `Phil\LiveStreamBundle\PhilLiveStreamBundle` et écrit
`config/packages/phil_live_stream.yaml` avec ses deux options. Sans Flex, enregistrez le bundle dans
`config/bundles.php` :

```php
Phil\LiveStreamBundle\PhilLiveStreamBundle::class => ['all' => true],
```

Le paquet exige PHP 8.5 ou une version plus récente, avec les extensions intl et mbstring, et Symfony 8.2 ou une
version plus récente.

## Les services qu'il demande

`StatusRefresher` lit l'heure dans le service `clock` et interroge Owncast par le service `http_client` :

```yaml
# config/packages/framework.yaml
framework:
    http_client: ~
```

Un conteneur qui n'a ni l'un ni l'autre se construit quand même, tant que rien n'emploie la vérification de l'état.
Les événements vont au service `event_dispatcher` quand il existe.

## Le contrôleur Stimulus

Le bouton de la façade est affiché et géré par le contrôleur `facade` de `assets/package.json`, enregistré sous
`phil--live-stream-bundle--facade` par le StimulusBundle de Symfony UX avec AssetMapper ou Webpack Encore. Sans lui,
le bloc garde le lien vers la plateforme.
