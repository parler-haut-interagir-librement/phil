<!-- phil-dev source-sha256=6901d0ca1c1850afe5c25f227427ffa4ec6eca59dae2d7b779701e3d4c38fe38 -->
# Installation

```sh
composer require phil/wiki-bundle
```

Enregistrez ensuite le bundle dans `config/bundles.php` :

```php
Phil\WikiBundle\PhilWikiBundle::class => ['all' => true],
```

Le paquet demande PHP 8.5 ou une version plus récente, Symfony 8.2.2 ou une version plus récente et Doctrine ORM 3.8 ou
une version plus récente.

## Les tables

Avec DoctrineBundle, le bundle ajoute le mapping de ses entités, par attributs, au gestionnaire d'entités par défaut.
Cinq tables portent le wiki : `phil_wiki_page`, `phil_wiki_revision`, `phil_wiki_link`, `phil_wiki_redirect` et
`phil_wiki_category`. Créez-les par une migration :

```sh
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

Chaque instant est associé au type `datetime_utc_immutable`, et les requêtes qui comparent des instants passent le même
type : un serveur web, une commande console et un worker Messenger dans des fuseaux différents lisent le même instant.
Le type SQL est celui de `datetime_immutable`. Un instant relu est en UTC ; affichez-le dans le fuseau du lecteur, comme
le fait le filtre `date` de Twig.

## Modification à plusieurs

Pour laisser plusieurs personnes modifier une page à la fois, installez `phil/edit-lock-bundle` et activez le magasin
de blocs, comme l'explique [Modification à plusieurs](collaborative-editing.md) :

```sh
composer require phil/edit-lock-bundle
```
