<!-- phil-dev source-sha256=2e1f703e0dd0e445eb5deea2b511992e2a2d3d52ec4f7f776c1b0d8d249a8fe7 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faire |
|---|---|
| Garder les sorties et les précommandes ailleurs | Faire pointer `Phil\PreordersBundle\Domain\Contract\PreorderStore` vers votre service |
| Facturer les précommandes sans le noyau commerce | Faire pointer `Phil\PreordersBundle\Application\Port\DeferredBilling` vers votre service |
| Aviser chaque acheteur de la sortie | Écouter `ReleaseNoticeDue`, par exemple avec phil/notifications-bundle |
| Débiter l'acheteur quand le solde est appelé | Écouter `BalanceCalled` de phil/commerce-bundle, ou `PreorderBilled`, et débiter `Preorders::amountDue()` |
| Rembourser une précommande retirée ou annulée | Écouter `PreorderWithdrawn` et `PreorderCancelled`, ou `DeferredSaleCancelled` du noyau |
| Annoncer une nouvelle date aux acheteurs | Écouter `ReleasePostponed` |

Les événements partent une fois le changement gardé par le magasin, par le service `event_dispatcher` s'il existe. Ils
portent le numéro de commande, la clé de la sortie et l'heure, jamais de données personnelles.
