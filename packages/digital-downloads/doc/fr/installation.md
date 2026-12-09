<!-- phil-dev source-sha256=4863861efbba556e9bd2bbdf5f854fef03a83379d30fa6cde12edc5d73c167c0 -->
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
    Phil\DigitalDownloads\FileContents: ~
```

## Les tables

`DownloadTables::configure()` ajoute les deux tables qui manquent au schéma — `phil_download_entitlements` et
`phil_download_pages` — pour les migrations de l'application. Donnez-lui la plateforme : sur MySQL et MariaDB, les
colonnes de texte prennent la collation `utf8mb4_bin`, pour qu'elles se comparent octet par octet, comme PostgreSQL et
SQLite les comparent.

```php
use Phil\DigitalDownloads\Doctrine\DownloadTables;

DownloadTables::configure($schema, $connection->getDatabasePlatform());
```

Les dates sont écrites en UTC, en texte à la microseconde. Un droit est unique par commande et produit, pour qu'une
commande payée deux fois n'accorde qu'une fois, quel que soit le niveau d'isolation.
