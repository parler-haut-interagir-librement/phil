<!-- phil-dev source-sha256=98bc9a001a1a731705af71fdc6a5f7acf2ed896f31a3d88e6ab6d030fc77a123 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faire |
|---|---|
| Garder les sorties et les précommandes ailleurs | Faire pointer `Phil\PreordersBundle\Domain\Contract\PreorderStore` vers votre service |
| Facturer les précommandes sans le noyau commerce | Faire pointer `Phil\PreordersBundle\Application\Port\DeferredBilling` vers votre service |
| Débiter l'acheteur quand le solde est appelé | Écouter `BalanceCalled` de phil/commerce-bundle, ou `PreorderBilled` |
| Rembourser une précommande retirée ou annulée | Écouter `PreorderWithdrawn` et `PreorderCancelled`, ou `DeferredSaleCancelled` du noyau |
| Annoncer une nouvelle date aux acheteurs | Écouter `ReleasePostponed` |

Les événements partent une fois le changement gardé par le magasin, par le service `event_dispatcher` s'il existe. Ils
portent le numéro de commande, la clé de la sortie et l'heure, jamais de données personnelles.
