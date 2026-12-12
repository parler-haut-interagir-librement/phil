<!-- phil-dev source-sha256=f4428cb9dcd6cec0d88d27fd51ca24097a72a0718896f07aa410a61729b98653 -->
# Points d'extension

## Ce que l'application implémente

| Interface | Côté | Rôle |
|---|---|---|
| `Phil\ContentTransfer\Contract\TargetSiteInterface` | cible | Trouve, crée et met à jour les enregistrements de l'application à partir des éléments. |
| `Phil\ContentTransfer\Contract\SourceSiteInterface` | source | Lit les enregistrements de l'application comme des éléments, seulement ceux qui peuvent quitter le site. |

Elles sont nommées par `import.target` et `export.source`, ou désignées par un alias de l'application.

## Ce qu'elle peut remplacer

| Service | Par défaut | Remplacé par |
|---|---|---|
| `Phil\ContentTransfer\Contract\IdentityMapInterface` | `DbalIdentityMap`, ou `InMemoryIdentityMap` avec `store: memory` | un alias vers une autre implémentation |
| `Phil\ContentTransferBundle\Application\Contract\ReceiptStoreInterface` | `DbalReceiptStore`, ou `InMemoryReceiptStore` | un alias vers une autre implémentation |
| `phil_content_transfer.http_client` | un `SafeHttpClient` sur le `http_client` de l'application | un service du même identifiant |

## Ce qu'elle appelle

`ContentTransfers` (`receive()`, `preview()`, `import()`) et `PackagePuller` (`pull()`, `sources()`) sont des services
publics : une page de l'application, ou un gestionnaire de messages, mène un transfert avec eux comme le font les
commandes. Les exceptions du bundle implémentent `ContentTransferBundleExceptionInterface` ; celles de la bibliothèque,
`ContentTransferExceptionInterface`.

## Stabilité

Jusqu'à la première version, les services et leurs arguments peuvent changer ; les interfaces et la configuration
gardent leur sens.
