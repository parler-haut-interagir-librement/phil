<!-- phil-dev source-sha256=d65856a8bdd1b322c0f7fe959d938622bbb7045fcf5e64bbab448836140616ce -->
# Installation

```sh
composer require phil/search-console-bundle
```

Symfony Flex inscrit le bundle et copie `config/packages/phil_search_console.yaml`, sa propriété d'exemple en
commentaire. Sans Flex, inscrivez-le dans `config/bundles.php` :

```php
Phil\SearchConsoleBundle\PhilSearchConsoleBundle::class => ['all' => true],
```

Le paquet exige PHP 8.5 ou une version plus récente, Symfony 8.2 ou une version plus récente, et Doctrine DBAL 4.

## Les tables

Avec le magasin par défaut, `doctrine`, les chiffres vivent dans deux tables de la connexion `default`, ou de celle que
nomme `connection` : `phil_search_console_days` et `phil_search_console_rows`. Quand l'ORM est installé, le bundle les
ajoute au schéma qu'il génère pour cette connexion, pour que `doctrine:migrations:diff` écrive la migration qui les
crée. Sans l'ORM, créez-les à partir de `FigureTables::configure()`.

## Ce qu'il faut installer d'autre

| Paquet | Pour |
|---|---|
| `symfony/messenger` et `symfony/scheduler` | La copie quotidienne dans un *worker*, dans l'horaire `phil_search_console` |
| `symfony/console` | `phil:search-console:copy` |
| `phil/reporting-bundle` | Les mesures et la série de chaque propriété dans ses tableaux de bord |
| `doctrine/orm` | Les tables ajoutées au schéma que génère l'ORM, et à ses migrations |

## Donner accès à une propriété

Un compte de service lit une propriété une fois que le propriétaire du site ajoute son adresse —
`name@project.iam.gserviceaccount.com` — comme utilisateur de la propriété dans Search Console, avec la permission
« Restreinte » : le bundle ne fait que lire. Créez le compte et sa clé JSON dans Google Cloud, avec l'API de Search
Console activée, et donnez la clé à l'application comme secret ou comme fichier hors du dépôt.
