<!-- phil-dev source-sha256=5743226bb3b6b9c9455588ff338d9f2e5cbc4725c4d80ee59c182860b405f2e2 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Phil\PreordersBundle\PhilPreordersBundle` | Le bundle : sa configuration `phil_preorders` et ses services. |
| `Domain\Release` | Une sortie : `announce()`, `postpone()`, `lock()`, `scheduleLock()`, `reopen()`, `release()`, `cancel()` ; `isLockedAt()`, `expectedOn()`, `locksAt()`. |
| `Domain\ReleaseState` | `Announced`, `Locked`, `Released`, `Cancelled` ; `isPending()`. |
| `Domain\Preorder` | Une commande qui attend une sortie : `place()`, `change()`, `remind()`, `stopReminders()`, `requestNotice()`, `notice()`, `withdraw()`, `bill()`, `lapse()`, `cancel()`, `retryCancellationNotice()`, `confirmCancellation()`, `retryBillingNotice()`, `confirmBilling()` ; `mayDeliver()`, `announcedTotal()`, le prix garanti, `addedUnits()`, `remindedAt()`, `remindersStopped()`, `noticedAt()`, `noticeRequestedAt()`, `awaitsNotice()`, `cancellationDueAt()`, `awaitsCancellationNotice()`, `billingDueAt()`, `awaitsBillingNotice()`. |
| `Domain\PreorderState` | `Open`, `Billed`, `Lapsed`, `Withdrawn`, `Cancelled`. |
| `Domain\PreorderLine` | Une ligne : la référence vendable, la quantité et la `Delivery`. |
| `Domain\Delivery` | `OnPurchase` ou `OnRelease`. |
| `Domain\Contract\PreorderStore` | Où sont gardées les sorties et les précommandes. |
| `Domain\Event\PreorderEvent` | La base de `PreorderPlaced`, `LockReminderDue`, `ReleaseNoticeDue`, `PreorderWithdrawn`, `PreorderBilled`, `PreorderLapsed`, `PreorderCancelled`. |
| `Domain\Event\LockReminderDue` | La sortie se verrouille bientôt : le rappeler à cet acheteur, qui peut encore changer sa précommande. |
| `Domain\Event\ReleaseNoticeDue` | La sortie est là : aviser cet acheteur, puis le confirmer, avant l'appel du solde. |
| `Domain\Event\ReleaseOut` | La sortie a eu lieu. |
| `Domain\Event\ReleasePostponed` | La date estimée a changé, avec la précédente. |
| `Domain\Event\ReleaseLockMoved` | L'heure de verrouillage a été fixée, déplacée ou retirée, avec la précédente. |
| `Domain\Event\ReleaseReopened` | Le verrouillage a été défait, avec la nouvelle heure de verrouillage. |
| `Domain\Exception\PreordersException` | Toutes les exceptions du bundle. |
| `Domain\Exception\InvalidPreorder` | Une valeur qu'aucune sortie ni précommande ne peut prendre. |
| `Domain\Exception\PreorderRefused` | Une étape que la sortie ou la précommande refuse là où elle en est. |
| `Application\Preorders` | `announce()`, `postpone()`, `lock()`, `scheduleLock()`, `reopen()`, `remind()`, `stopReminders()`, `place()`, `change()`, `withdraw()`, `confirmNotice()`, `release()`, `confirmBilling()`, `cancel()`, `confirmCancellation()`, `find()`, `findRelease()`, `mayDeliver()`, `amountDue()`. |
| `Application\PreorderFailures` | Ce qui a échoué pendant un passage de `release()` ou de `cancel()` : `all()`, `first()`, `contains()`, `add()`, `count()`. |
| `Application\Port\DeferredBilling` | Comment une précommande se paie plus tard : `open()`, `guaranteePrice()`, `bill()`, `cancel()`, `amountDue()`. |
| `Application\Port\BillingOutcome` | `Called`, `Paid` ou `Unpaid`. |
| `Application\Port\UnitOfWork` | Écrit une précommande et sa vente différée ensemble : `transactional()`. |
| `Infrastructure\Commerce\CommerceDeferredBilling` | La facturation par les ventes différées de phil/commerce-bundle. |
| `Infrastructure\Doctrine\DbalPreorderStore` | Le magasin en deux tables, par Doctrine DBAL. |
| `Infrastructure\Doctrine\DoctrineUnitOfWork` | L'unité de travail dans une transaction du gestionnaire d'entités, remis à neuf après un échec. |
| `Infrastructure\Doctrine\PreorderTables` | Les tables `phil_preorders_releases` et `phil_preorders_preorders`. |
| `Infrastructure\Doctrine\PreorderSchemaListener` | Ajoute les tables au schéma que génère l'ORM. |
| `Infrastructure\Memory\InMemoryPreorderStore` | Le magasin en mémoire, pour les tests. |
| `Infrastructure\Console\ReleaseCommand` | `phil:preorders:release <clé> [--batch=100] [--cancel]`. |
| `Infrastructure\Console\RemindCommand` | `phil:preorders:remind <clé> [--batch=100]`. |
