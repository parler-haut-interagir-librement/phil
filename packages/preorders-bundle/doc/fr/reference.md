<!-- phil-dev source-sha256=4c8eb63d2794cfa54c9b826af7b4249e87e867f263242e0737e023ac6fb603c5 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Phil\PreordersBundle\PhilPreordersBundle` | Le bundle : sa configuration `phil_preorders` et ses services. |
| `Domain\Release` | Une sortie : `announce()`, `postpone()`, `lock()`, `release()`, `cancel()` ; `isLockedAt()`, `expectedOn()`, `locksAt()`. |
| `Domain\ReleaseState` | `Announced`, `Locked`, `Released`, `Cancelled` ; `isPending()`. |
| `Domain\Preorder` | Une commande qui attend une sortie : `place()`, `change()`, `notice()`, `withdraw()`, `bill()`, `lapse()`, `cancel()` ; `mayDeliver()`, `announcedTotal()`, `noticedAt()`, `guaranteedAmountDue()`. |
| `Domain\PreorderState` | `Open`, `Billed`, `Lapsed`, `Withdrawn`, `Cancelled`. |
| `Domain\PreorderLine` | Une ligne : la référence vendable, la quantité et la `Delivery`. |
| `Domain\Delivery` | `OnPurchase` ou `OnRelease`. |
| `Domain\Contract\PreorderStore` | Où sont gardées les sorties et les précommandes. |
| `Domain\Event\PreorderEvent` | La base de `PreorderPlaced`, `ReleaseNoticeDue`, `PreorderWithdrawn`, `PreorderBilled`, `PreorderLapsed`, `PreorderCancelled`. |
| `Domain\Event\ReleaseNoticeDue` | La sortie est là : aviser cet acheteur, avant l'appel du solde. |
| `Domain\Event\ReleaseOut` | La sortie a eu lieu. |
| `Domain\Event\ReleasePostponed` | La date estimée a changé, avec la précédente. |
| `Domain\Exception\PreordersException` | Toutes les exceptions du bundle. |
| `Domain\Exception\InvalidPreorder` | Une valeur qu'aucune sortie ni précommande ne peut prendre. |
| `Domain\Exception\PreorderRefused` | Une étape que la sortie ou la précommande refuse là où elle en est. |
| `Application\Preorders` | `announce()`, `postpone()`, `lock()`, `place()`, `change()`, `withdraw()`, `release()`, `cancel()`, `find()`, `findRelease()`, `mayDeliver()`, `amountDue()`. |
| `Application\Port\DeferredBilling` | Comment une précommande se paie plus tard : `open()`, `bill()`, `cancel()`, `amountDue()`. |
| `Application\Port\BillingOutcome` | `Called`, `Paid` ou `Unpaid`. |
| `Infrastructure\Commerce\CommerceDeferredBilling` | La facturation par les ventes différées de phil/commerce-bundle. |
| `Infrastructure\Doctrine\DbalPreorderStore` | Le magasin en deux tables, par Doctrine DBAL. |
| `Infrastructure\Doctrine\PreorderTables` | Les tables `phil_preorders_releases` et `phil_preorders_preorders`. |
| `Infrastructure\Doctrine\PreorderSchemaListener` | Ajoute les tables au schéma que génère l'ORM. |
| `Infrastructure\Memory\InMemoryPreorderStore` | Le magasin en mémoire, pour les tests. |
| `Infrastructure\Console\ReleaseCommand` | `phil:preorders:release <clé> [--batch=100] [--cancel]`. |
