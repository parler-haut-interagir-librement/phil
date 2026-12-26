<!-- phil-dev source-sha256=408c302ac45cf4b11756056dbb575f17ada672ec34843d643c6bec180980352d -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Phil\OwnershipTransferBundle\PhilOwnershipTransferBundle` | Le bundle : sa configuration `phil_ownership_transfer` et ses services. |
| `Phil\OwnershipTransferBundle\Application\Contract\MemberDirectoryInterface` | Le membre connecté, et le destinataire que nomme un propriétaire. |
| `Phil\OwnershipTransferBundle\Application\Message\ExpireOffers` | Le message qui termine les offres dont le temps est écoulé. |
| `Phil\OwnershipTransferBundle\Application\Exception\OwnershipTransferBundleExceptionInterface` | Toute exception du bundle. |
| `Phil\OwnershipTransferBundle\Application\Exception\StoredTransferUnreadable` | Une ligne de la table que le bundle n'a jamais écrite. |
| `Phil\OwnershipTransferBundle\Infrastructure\Doctrine\DbalOwnershipTransferStore` | Le magasin sur Doctrine DBAL. |
| `Phil\OwnershipTransferBundle\Infrastructure\Doctrine\DbalTransaction` | La transaction, sur la connexion du magasin, qui déplace une ressource et l'enregistre. |
| `Phil\OwnershipTransferBundle\Infrastructure\Doctrine\OwnershipTransferTables` | La table et ses index, décrits une fois. |
| `Phil\OwnershipTransferBundle\Infrastructure\Doctrine\OwnershipTransferSchemaListener` | Ajoute la table au schéma que génère l'ORM. |
| `Phil\OwnershipTransferBundle\Infrastructure\Http\OfferController` | Les offres du membre, et une offre à accepter, refuser ou annuler. |
| `Phil\OwnershipTransferBundle\Infrastructure\Http\ResourceController` | La page d'une ressource pour son propriétaire, l'offre, et le transfert imposé. |
| `Phil\OwnershipTransferBundle\Infrastructure\Http\Access` | Le membre connecté, et le mode sudo. |
| `Phil\OwnershipTransferBundle\Infrastructure\Http\TransferGuard` | Le jeton CSRF des formulaires. |
| `Phil\OwnershipTransferBundle\Infrastructure\Http\Pages` | Les pages rendues dans leur mise en page. |
| `Phil\OwnershipTransferBundle\Infrastructure\Http\Refusal` | Pourquoi un formulaire a été refusé : son message et son statut. |
| `Phil\OwnershipTransferBundle\Infrastructure\Security\TokenMemberDirectory` | L'annuaire par défaut, sur l'utilisateur Symfony. |
| `Phil\OwnershipTransferBundle\Infrastructure\Messenger\ExpireOffersHandler` | Termine les offres dont le temps est écoulé, sur `ExpireOffers`. |
| `Phil\OwnershipTransferBundle\Infrastructure\Scheduler\OwnershipTransferSchedule` | L'horaire `phil_ownership_transfer`. |
| `Phil\OwnershipTransferBundle\Infrastructure\Console\ExpireCommand` | La commande `phil:ownership-transfer:expire`. |
| `Phil\OwnershipTransferBundle\Infrastructure\Privacy\OwnershipTransferPrivacy` | Le module `ownership_transfer` de phil/privacy-bundle. |
| `Phil\OwnershipTransferBundle\Infrastructure\DependencyInjection\RequirementsPass` | Arrête la construction sans registre des propriétaires, ou avec les pages sans protection CSRF ni Security. |

## Services

| Service | Public | Ce qu'il est |
|---|---|---|
| `Phil\OwnershipTransfer\OwnershipTransfers` | oui | Le service de la bibliothèque |
| `Phil\OwnershipTransfer\Contract\OwnershipTransferStoreInterface` | oui | Alias du magasin |
| `Phil\OwnershipTransfer\Contract\TransferPolicyInterface` | oui | Alias de la règle |
| `Phil\OwnershipTransfer\Contract\OwnerRegistryInterface` | oui, quand `owners` le nomme | Alias du registre de l'application |
| `Phil\OwnershipTransferBundle\Infrastructure\Http\OfferController`, `ResourceController` | oui | Les pages |
