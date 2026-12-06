<!-- phil-dev source-sha256=b24dd2148055a5cb361899eec538df579e2f12c9fe04287e8f8e6bd7303c1f6c -->
# Installation

```sh
composer require phil/series-bundle
```

Puis enregistrez le bundle dans `config/bundles.php` :

```php
Phil\SeriesBundle\PhilSeriesBundle::class => ['all' => true],
```

Le paquet demande PHP 8.5 ou une version plus récente, Symfony 8.2 ou une version plus récente et Doctrine ORM 3.8 ou
une version plus récente.

## Les tables

Avec DoctrineBundle, le bundle ajoute l'association de ses entités, par attributs, au gestionnaire d'entités par défaut.
Cinq tables tiennent les séries : `phil_series`, `phil_series_season`, `phil_series_entry`, `phil_series_reading` et
`phil_series_start`. Créez-les par une migration :

```sh
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

Un autre gestionnaire d'entités se nomme par l'option `entity_manager`, comme le montre
[Configuration](configuration.md).

Chaque instant est associé au type `datetime_utc_immutable`, et les requêtes qui comparent des instants passent le même
type : un serveur web, une commande console et un worker Messenger dans des fuseaux différents lisent le même instant.
Le type SQL est celui de `datetime_immutable`. Un instant relu est en UTC ; affichez-le dans le fuseau du lecteur, comme
le fait le filtre `date` de Twig.
