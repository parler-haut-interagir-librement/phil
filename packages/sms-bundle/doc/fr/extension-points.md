<!-- phil-dev source-sha256=256eb48909be076f5ba1ded8edc42cc49d5d41606d2de2140d7e72d68cd72834 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faire |
|---|---|
| Garder les changements de consentement dans une base de données | Nommer une connexion Doctrine dans `phil_sms.consent_connection`, ou implémenter `Domain\Contract\ConsentStoreInterface` et nommer le service dans `phil_sms.consent_store` |
| Envoyer par un autre transport | Configurer le texter de `symfony/notifier` ; le bundle prend le `TexterInterface` quel qu'il soit |
| Réagir à un texto envoyé ou reçu | Écouter `SmsSent` ou `SmsReceived` |
| Réagir à un changement de consentement | Écouter `RecipientOptedOut` ou `RecipientOptedIn` |
| Suivre la livraison d'un texto | Écouter `DeliveryReported`, et nommer le webhook du fournisseur dans `remote_event_consumers` |

Un magasin ajoute chaque changement et n'en modifie ni n'en retire aucun : `latest()` rend le dernier changement d'un
numéro, `history()` tous, le plus ancien d'abord. Les événements partent par le service `event_dispatcher`, quand il
existe.
