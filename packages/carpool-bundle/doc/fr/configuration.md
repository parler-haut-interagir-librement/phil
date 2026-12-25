<!-- phil-dev source-sha256=1dc85b53c637bc24bf23fbe632e04b346799fe4bd73f6b041fef41f70895119b -->
# Configuration

La configuration du bundle se trouve sous `phil_carpool` :

```yaml
# config/packages/phil_carpool.yaml
phil_carpool:
    max_seats: 7
    cost_sharing:
        currency: CAD
        rate_per_km: '0.54'
    geocoder: Phil\Geo\Geocoding\Geocoder
    directory: App\Carpool\MemberNames
    notifications:
        ride_changed: ~
    purge:
        after_days: 14
        schedule: { enabled: true, time: '04:00' }
```

| Option | Valeur par défaut | Effet |
|---|---|---|
| `enabled` | `true` | Enregistre les services du bundle ; `false` n'en enregistre aucun. |
| `entity_manager` | `default` | Le gestionnaire d'entités Doctrine des tables, sur lequel les entités sont mappées. |
| `layout` | `@PhilCarpool/layout.html.twig` | Le gabarit dont héritent les pages, avec les blocs `title` et `content`. |
| `max_seats` | `7` | Le plus de places qu'une voiture a pour des passagers, de 1 à 50. |
| `cost_sharing.currency` | `CAD` | Le code ISO 4217 de la monnaie des contributions. |
| `cost_sharing.rate_per_km` | `'0.54'` | Ce que coûte un kilomètre, pour toute la voiture, en décimal entre guillemets, sans plus de décimales que n'en a la monnaie. `'0'` pour des trajets gratuits seulement. |
| `geocoder` | `null` | Un `Geocoder` de `phil/geo` qui trouve l'endroit tapé, pour trier les trajets par distance. Le service de l'exemple est celui de `phil/geo-bundle`. |
| `identity` | `null` | Un `MemberIdentity` : qui lit. L'utilisateur connecté si la valeur est nulle. |
| `access` | `null` | Un `EventAccess` : qui participe, qui est de l'équipe. Les voteurs si la valeur est nulle. |
| `directory` | `null` | Un `MemberDirectory` : les noms affichés. Sans lui, chaque personne est « Un participant ». |
| `meetings` | `null` | Un `MemberMeetings` : qui ne partage pas une voiture. Les blocages de `phil/user-blocks-bundle` si la valeur est nulle. |
| `messages` | `null` | Un `MessageLinks` : la page pour écrire à un membre. Celle de `phil/conversation-bundle` si la valeur est nulle. |
| `notifications.seat_requested` | `carpool.seat_requested` | Le type de notification envoyé à la personne au volant quand on lui demande des places. |
| `notifications.seat_proposed` | `carpool.seat_proposed` | À une personne en attente, quand l'équipe propose une place. |
| `notifications.seat_accepted` | `carpool.seat_accepted` | Au passager accepté. |
| `notifications.seat_declined` | `carpool.seat_declined` | Au passager refusé, ou dont les places sont reprises. |
| `notifications.seat_withdrawn` | `carpool.seat_withdrawn` | À la personne au volant, quand un passager ne vient plus. |
| `notifications.ride_changed` | `carpool.ride_changed` | Aux passagers acceptés, quand le trajet est modifié. |
| `notifications.ride_cancelled` | `carpool.ride_cancelled` | Aux passagers, quand le trajet n'a plus lieu. |
| `purge.after_days` | `14` | Combien de jours après un événement tout est supprimé, de 7 à 366 : un retour peut partir jusqu'à une semaine après. |
| `purge.schedule.enabled` | `false` | Exécute la purge chaque jour avec Symfony Scheduler ; la recette Flex l'active. |
| `purge.schedule.time` | `'04:00'` | Son heure en UTC, entre guillemets. |

## Le taux au kilomètre

La valeur par défaut, 0,54 CAD, vient du Québec : depuis le 10 octobre 2020, c'est le plus que les personnes transportées
dans une automobile peuvent payer ensemble, par kilomètre parcouru, pour que le trajet soit exempté de la Loi concernant
le transport rémunéré de personnes par automobile (chapitre T-11.2, article 168, paragraphe 5°, et chapitre T-11.2, r. 4,
article 84). C'est ce montant qui compte là-bas, pas le coût réel du trajet. L'exemption vise un véhicule de promenade,
dont la personne au volant décide de la destination finale et prend des passagers de façon accessoire : une navette n'est
pas du covoiturage. Lisez le texte à jour avant de vous y fier.

Le règlement permet aussi d'ajouter le stationnement, les péages et les traversiers ; le bundle ne les prend pas encore
en charge.

Ailleurs, réglez le taux selon la loi du lieu. À bien des endroits, une personne qui reçoit plus qu'un montant fixé par la
loi, ou plus que le coût du trajet, devient un transporteur rémunéré, avec d'autres obligations.

Le plafond par place reste sous le taux, puisque la personne au volant garde sa part : voyez
[les frais](rides.md#les-frais).
