<!-- phil-dev source-sha256=3a3c20d435daa89c32e8a8bbb6cf155974b7a54d824670544d0c80ac7884dd36 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Phil\ContentTransferBundle\PhilContentTransferBundle` | Le bundle : sa configuration `phil_content_transfer` et ses services. |
| `Phil\ContentTransferBundle\Application\ContentTransfers` | Reçoit un paquet, le prévisualise et l'importe. |
| `Phil\ContentTransferBundle\Application\PackagePuller` | Tire un paquet d'un site source configuré. |
| `Phil\ContentTransferBundle\Application\PackageSource` | Un site source : son export, son identifiant, son jeton ; `carriesTokenSafely()`, si son jeton peut aller à une adresse. |
| `Phil\ContentTransferBundle\Application\Receipt` | Un paquet reçu, et le résultat de son import. |
| `Phil\ContentTransferBundle\Application\Contract\ReceiptStoreInterface` | Les paquets reçus, chacun avec son document jusqu'à l'import. |
| `Phil\ContentTransferBundle\Application\InMemoryReceiptStore` | Les reçus en mémoire. |
| `Phil\ContentTransferBundle\Application\Exception\ContentTransferBundleExceptionInterface` | Toutes les exceptions du bundle. |
| `Phil\ContentTransferBundle\Application\Exception\PullFailed` | Un paquet n'a pas pu être tiré. |
| `Phil\ContentTransferBundle\Application\Exception\ForeignPackage` | Un paquet nomme un autre site que celui attendu. |
| `Phil\ContentTransferBundle\Application\Exception\ReceiptNotFound` | Aucun paquet à importer sous cet identifiant. |
| `Phil\ContentTransferBundle\Application\Exception\StoredReceiptUnreadable` | Une ligne des reçus que le bundle n'a jamais écrite. |
| `Phil\ContentTransferBundle\Application\Exception\IdentityCollision` | La table des correspondances compare l'identifiant comme égal à celui d'un autre, dans une collation qui complète. |
| `Phil\ContentTransferBundle\Infrastructure\Doctrine\DbalIdentityMap` | La table des correspondances sur Doctrine DBAL. |
| `Phil\ContentTransferBundle\Infrastructure\Doctrine\DbalReceiptStore` | Les reçus sur Doctrine DBAL. |
| `Phil\ContentTransferBundle\Infrastructure\Doctrine\ContentTransferTables` | Les deux tables, décrites une fois. |
| `Phil\ContentTransferBundle\Infrastructure\Doctrine\ContentTransferSchemaListener` | Ajoute les tables au schéma que l'ORM génère. |
| `Phil\ContentTransferBundle\Infrastructure\Http\ExportController` | L'export du site source, derrière des jetons porteurs. |
| `Phil\ContentTransferBundle\Infrastructure\Console\PullCommand` | La commande `phil:content-transfer:pull`. |
| `Phil\ContentTransferBundle\Infrastructure\Console\ReceiveCommand` | La commande `phil:content-transfer:receive`. |
| `Phil\ContentTransferBundle\Infrastructure\Console\ImportCommand` | La commande `phil:content-transfer:import`. |
| `Phil\ContentTransferBundle\Infrastructure\Console\PurgeCommand` | La commande `phil:content-transfer:purge`. |
| `Phil\ContentTransferBundle\Infrastructure\DependencyInjection\ConfiguredRules` | Les règles d'import de la configuration. |
| `Phil\ContentTransferBundle\Infrastructure\DependencyInjection\RequirementsPass` | Arrête la construction quand un côté actif n'a pas son site. |

## Services

| Service | Public | Ce qu'il est |
|---|---|---|
| `Phil\ContentTransferBundle\Application\ContentTransfers` | oui | Les transferts du site cible, quand l'import est actif. |
| `Phil\ContentTransferBundle\Application\PackagePuller` | oui | Le tirage, quand l'import est actif. |
| `Phil\ContentTransfer\Contract\IdentityMapInterface` | oui | Un alias vers la table des correspondances du magasin. |
| `Phil\ContentTransferBundle\Application\Contract\ReceiptStoreInterface` | oui | Un alias vers les reçus du magasin. |
| `phil_content_transfer.rules` | non | Les `Rules` configurées. |
| `phil_content_transfer.http_client` | non | Le `SafeHttpClient` des tirages. |
| `phil_content_transfer.origin` | non | L'`Origin` de ce site, quand l'export est actif. |
| `Phil\ContentTransferBundle\Infrastructure\Http\ExportController` | oui | L'export, quand il est actif. |
