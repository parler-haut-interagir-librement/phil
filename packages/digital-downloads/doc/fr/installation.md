<!-- phil-dev source-sha256=e086c3124ec1b0b802533082ee85935d7615fa1857c650a81c6efdfd7540f84c -->
# Installation

```sh
composer require phil/digital-downloads
```

Le paquet demande PHP 8.5 ou une version plus récente avec les extensions `mbstring` et `sodium`, `doctrine/dbal` 4.6,
`symfony/http-foundation` 8.2, `psr/clock` et `phil/pdf-watermark`.

## Les services

`Downloads` prend quatre services et une durée :

| Argument | Quoi donner |
|---|---|
| `store` | `DbalEntitlementStore` sur la connexion de l'application, ou `InMemoryEntitlementStore` dans les tests |
| `catalog` | Le `Contract\Catalog` de l'application, ou `InMemoryCatalog` quand les produits vivent dans son code |
| `signer` | Un `UriSigner` sur le secret de l'application ; le service `uri_signer` de Symfony convient |
| `clock` | Une horloge PSR-20 : le service `clock` de Symfony, une `MockClock` dans les tests |
| `lifetime` | Combien de temps un lien fonctionne, en secondes : 900 par défaut, de 60 à 86 400 |

`Giveaways` prend `Downloads`, le catalogue, un `Contract\ClaimStore` — `DbalClaimStore` sur la même connexion, ou
`InMemoryClaimStore` dans les tests —, l'horloge, et combien de temps un lien de confirmation fonctionne : 86 400
secondes par défaut, de 600 à 604 800.

`FileContents` prend le `Contract\FileReader` de l'application, qui lit les octets d'une clé de stockage, et un
`Watermarker` si la ligne par défaut ne convient pas.

```yaml
services:
    Phil\DigitalDownloads\Doctrine\DbalEntitlementStore: ~
    Phil\DigitalDownloads\Contract\EntitlementStore: '@Phil\DigitalDownloads\Doctrine\DbalEntitlementStore'
    Phil\DigitalDownloads\Downloads:
        arguments:
            $signer: '@uri_signer'
            $lifetime: 900
    Phil\DigitalDownloads\Doctrine\DbalClaimStore: ~
    Phil\DigitalDownloads\Contract\ClaimStore: '@Phil\DigitalDownloads\Doctrine\DbalClaimStore'
    Phil\DigitalDownloads\Giveaways: ~
    Phil\DigitalDownloads\FileContents: ~
```

## Les tables

`DownloadTables::configure()` ajoute les trois tables qui manquent au schéma — `phil_download_entitlements`,
`phil_download_pages` et `phil_download_claims` — pour les migrations de l'application. Donnez-lui la plateforme : sur
MySQL et MariaDB, les colonnes de texte prennent la collation `utf8mb4_bin`, pour qu'elles se comparent octet par octet,
comme PostgreSQL et SQLite les comparent.

```php
use Phil\DigitalDownloads\Doctrine\DownloadTables;

DownloadTables::configure($schema, $connection->getDatabasePlatform());
```

Les dates sont écrites en UTC, en texte à la microseconde. Un droit est unique par commande et produit, pour qu'une
commande payée deux fois n'accorde qu'une fois, quel que soit le niveau d'isolation ; une demande de produit gratuit
est unique par adresse et produit, et prise par sa confirmation en un seul `DELETE`, pour qu'un lien confirmé deux fois
n'accorde qu'une fois.

## Déplacer les droits de la 0.1

Jusqu'à la 0.1.1, un droit était gardé sous son adresse entièrement en minuscules ; depuis la 0.2.0, sous l'adresse
telle que la boutique l'a reçue, son domaine en minuscules, puisque deux boîtes peuvent ne différer que par la casse
de leur partie locale. Un acheteur dont l'adresse a des majuscules ne retrouve plus les droits de la 0.1 sur sa page.
`KeyMigration` les déplace, une fois, après la mise à jour :

```php
use Phil\DigitalDownloads\Doctrine\KeyMigration;

$migration = new KeyMigration($connection);
$plan = $migration->plan(fn (string $order): ?string => $orders->find($order)?->email);

if (!$plan->isRefused()) {
    $migration->apply($plan);
}
```

`plan()` ne change rien. Il demande une fois l'adresse de chaque commande, et la rapproche de la clé de ses droits :

- **Une clé dont les commandes donnent une adresse** est déplacée vers elle, dans `moves`.
- **Une clé dont les commandes donnent deux adresses ou plus**, comme `Zoe@example.org` et `zoe@example.org`, est
  partagée par deux boîtes, dans `shared` : aucun de ses droits n'est déplacé, et une personne décide à qui revient
  chacun.
- **Une commande dont la boutique ne donne pas l'adresse**, ou en donne une d'une autre clé, reste où elle est, dans
  `unknown` : les produits gratuits, dont `Giveaways::orderOf()` a fait les commandes à partir de l'adresse en
  minuscules, en font partie.

`apply()` déplace les droits de `moves` en une transaction ; un droit dont la clé a changé depuis le plan reste. Les
pages de téléchargement et les demandes de produits gratuits restent sous leur clé : un acheteur dont les droits ont été
déplacés redemande sa page. Avec phil/digital-downloads-bundle, la commande `phil:digital-downloads:migrate-keys` le
fait.
