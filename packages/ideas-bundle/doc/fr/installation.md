<!-- phil-dev source-sha256=841dae811b41c94cb9126359a6f937fce64e1d36f7cfb26dfc776e0d690ad696 -->
# Installation

```sh
composer require phil/ideas-bundle
```

Enregistrez ensuite le bundle dans `config/bundles.php` :

```php
Phil\IdeasBundle\PhilIdeasBundle::class => ['all' => true],
```

Le paquet demande PHP 8.5 ou une version plus récente avec mbstring, Symfony 8.2 ou une version plus récente et
Doctrine ORM 3.8 ou une version plus récente. Il installe `phil/ranking`, `symfony/clock`, `symfony/config`,
`symfony/dependency-injection` et `symfony/uid`.

## Paquets facultatifs

| Paquet | Ce qu'il apporte | Configuration |
|---|---|---|
| `phil/poll-bundle` | Les consultations : un choix parmi des idées par un sondage | `consultations.enabled: true` |
| `symfony/console` | La commande `phil:ideas:maintain` | aucune : l'installer suffit |

Des consultations activées sans phil/poll-bundle, et sans service de l'application sous `consultations.service`, font
échouer la construction du conteneur avec la ligne `composer require` à lancer.

## Les tables

Avec le magasin `doctrine` par défaut, le bundle mappe ses entités sur le gestionnaire d'entités nommé par
`entity_manager` (`default`), à partir d'attributs, dans quatre tables :

| Table | Ce qu'elle garde |
|---|---|
| `phil_ideas_idea` | Les idées : tableau, auteur, titre, texte, statut, nombre d'appuis, réponse, seuil, cible de fusion, clé Hot |
| `phil_ideas_support` | Une ligne par membre et par idée appuyée, avec son tableau et s'il compte dans le budget |
| `phil_ideas_update` | L'historique de chaque idée : les changements de statut avec leur raison, et les réponses |
| `phil_ideas_consultation` | Les consultations : tableau, sondage, question, idées, type de bulletin, clôture, résultat |

Générez la migration comme pour les entités de l'application :

```sh
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

Chaque instant est associé au type `datetime_utc_immutable`, et les requêtes qui comparent des instants passent le même
type : un serveur web, une commande console et un worker Messenger dans des fuseaux différents lisent le même instant.
Le type SQL est celui de `datetime_immutable`. Un instant relu est en UTC ; affichez-le dans le fuseau du lecteur, comme
le fait le filtre `date` de Twig.

## La maintenance

La clé Hot d'une idée est gardée, si bien qu'un tableau trie en SQL ; elle décroît avec le temps, et la maintenance la
recalcule jusqu'à ce qu'elle se stabilise. Les consultations qui ont un instant de clôture se ferment quand la
maintenance passe après lui. Lancez-la toutes les quelques minutes, par une ligne de *cron* ou un horaire de
l'application :

```sh
bin/console phil:ideas:maintain
```

Elle rafraîchit 500 clés par passage par défaut, au plus 1 000 avec `--limit`, et ferme jusqu'à 100 consultations ;
`--keys` et `--consultations` ne lancent qu'une partie.
