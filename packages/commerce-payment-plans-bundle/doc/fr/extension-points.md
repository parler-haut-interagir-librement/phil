<!-- phil-dev source-sha256=ca7f1d5bfd4632543eed097d0bec4248a5f8d165a435bbcc4691220bdd80beab -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Stocker les plans autrement | Créez un alias de `PaymentPlanRepository` vers votre propre service, qui refuse une copie plus vieille que le plan qu'il garde ; `InMemoryPaymentPlans` sert aux tests |
| Envoyer l'échéancier, un reçu ou l'avis d'un refus | Écoutez `PaymentPlanOpened`, `InstalmentPaid` ou `InstalmentDeclined`, et lisez le plan dans `PaymentPlanRepository` |
| Rembourser un plan en défaut ou annulé | Écoutez `PaymentPlanDefaulted` ou `PaymentPlanCancelled`, et remboursez par `Payments` du commerce |
| Prélever les versements dus | Lancez `PaymentPlans::due()` et `lapse()` selon un horaire, comme le montre [Utilisation](usage.md) |
| Expédier une fois payé | Interrogez `DeferredSales::mayFulfil()` du commerce, qui reste faux jusqu'au dernier versement |
