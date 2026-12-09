<!-- phil-dev source-sha256=c869a8d9af4a324b9138006785d9d349e3e3ed3ab6c8ef39fc8887b8c9b11a21 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Phil\PreordersBundle\PhilPreordersBundle` | Le bundle : sa configuration `phil_preorders` et ses services. |
| `Domain\Release` | Une sortie : `announce()`, `postpone()`, `lock()`, `release()`, `cancel()` ; `isLockedAt()`, `expectedOn()`, `locksAt()`. |
| `Domain\ReleaseState` | `Announced`, `Locked`, `Released`, `Cancelled` ; `isPending()`. |
| `Domain\Preorder` | Une commande qui attend une sortie : `place()`, `change()`, `withdraw()`, `bill()`, `lapse()`, `cancel()` ; `mayDeliver()`. |
| `Domain\PreorderState` | `Open`, `Billed`, `Lapsed`, `Withdrawn`, `Cancelled`. |
| `Domain\PreorderLine` | Une ligne : la référence vendable, la quantité et la `Delivery`. |
| `Domain\Delivery` | `OnPurchase` ou `OnRelease`. |
| `Domain\Contract\PreorderStore` | Où sont gardées les sorties et les précommandes. |
| `Domain\Event\PreorderEvent` | La base de `PreorderPlaced`, `PreorderWithdrawn`, `PreorderBilled`, `PreorderLapsed`, `PreorderCancelled`. |
| `Domain\Event\ReleaseOut` | La sortie a eu lieu. |
| `Domain\Event\ReleasePostponed` | La date estimée a changé, avec la précédente. |
| `Domain\Exception\PreordersException` | Toutes les exceptions du bundle. |
| `Domain\Exception\InvalidPreorder` | Une valeur qu'aucune sortie ni précommande ne peut prendre. |
| `Domain\Exception\PreorderRefused` | Une étape que la sortie ou la précommande refuse là où elle en est. |
| `Application\Preorders` | `announce()`, `postpone()`, `lock()`, `place()`, `change()`, `withdraw()`, `release()`, `cancel()`, `find()`, `findRelease()`, `mayDeliver()`. |
| `Application\Port\DeferredBilling` | Comment une précommande se paie plus tard : `open()`, `bill()`, `cancel()`. |
| `Application\Port\BillingOutcome` | `Called`, `Paid` ou `Unpaid`. |
| `Infrastructure\Commerce\CommerceDeferredBilling` | La facturation par les ventes différées de phil/commerce-bundle. |
| `Infrastructure\Doctrine\DbalPreorderStore` | Le magasin en deux tables, par Doctrine DBAL. |
| `Infrastructure\Doctrine\PreorderTables` | Les tables `phil_preorders_releases` et `phil_preorders_preorders`. |
| `Infrastructure\Doctrine\PreorderSchemaListener` | Ajoute les tables au schéma que génère l'ORM. |
| `Infrastructure\Memory\InMemoryPreorderStore` | Le magasin en mémoire, pour les tests. |
| `Infrastructure\Console\ReleaseCommand` | `phil:preorders:release <clé> [--batch=100] [--cancel]`. |
