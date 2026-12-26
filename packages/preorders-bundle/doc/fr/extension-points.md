<!-- phil-dev source-sha256=2f16cca0271b850faa0ea3f2d9dd70ec61c4af22e7b10ee188824a62a5158e13 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faire |
|---|---|
| Garder les sorties et les précommandes ailleurs | Faire pointer `Phil\PreordersBundle\Domain\Contract\PreorderStore` vers votre service |
| Facturer les précommandes sans le noyau commerce | Faire pointer `Phil\PreordersBundle\Application\Port\DeferredBilling` vers votre service |
| Aviser chaque acheteur de la sortie | Écouter `ReleaseNoticeDue`, par exemple avec phil/notifications-bundle, puis appeler `Preorders::confirmNotice()` : aucun solde n'est appelé avant |
| Garder les ventes différées hors du gestionnaire d'entités par défaut | Faire pointer `Phil\PreordersBundle\Application\Port\UnitOfWork` vers votre service |
| Débiter l'acheteur quand le solde est appelé | Écouter `PreorderBilled`, envoyé une fois le solde écrit, et non `BalanceCalled` de phil/commerce-bundle, envoyé avant, et débiter `Preorders::amountDue()`, ou `DeferredSales::amountDue()` : les deux appliquent la garantie de prix. Débiter une fois par numéro de commande, puis appeler `Preorders::confirmBilling()` : la facturation est annoncée de nouveau d'ici là |
| Rembourser une précommande retirée | Écouter `PreorderWithdrawn` |
| Rembourser une précommande annulée | Écouter `PreorderCancelled`, rembourser une fois par paiement, puis appeler `Preorders::confirmCancellation()` : l'annulation est annoncée de nouveau d'ici là |
| Annoncer une nouvelle date aux acheteurs | Écouter `ReleasePostponed` |
| Rappeler le verrouillage à chaque acheteur | Écouter `LockReminderDue`, avec un lien qui appelle `Preorders::stopReminders()` |
| Annoncer une nouvelle heure de verrouillage ou une réouverture | Écouter `ReleaseLockMoved` et `ReleaseReopened` |

Les événements partent une fois le changement gardé par le magasin, par le service `event_dispatcher` s'il existe. Ils
portent le numéro de commande, la clé de la sortie et l'heure, jamais de données personnelles.
