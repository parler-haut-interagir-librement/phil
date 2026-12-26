<!-- phil-dev source-sha256=ae8f11df349d317e06b73d938ff22cc326d6b7b464047299af06eafc2fc3ce8a -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

## Les ports

Écrivez un service qui implémente le port, dans `Phil\CarpoolBundle\Application\Contract`, et nommez-le dans l'option :

| Port | Option | Ce qu'il dit |
|---|---|---|
| `MemberIdentity` | `identity` | Qui lit |
| `EventAccess` | `access` | Qui participe à un événement, qui est de son équipe |
| `MemberDirectory` | `directory` | Les noms affichés |
| `MemberMeetings` | `meetings` | Qui ne partage pas une voiture |
| `MessageLinks` | `messages` | La page pour écrire à un membre |

Remplacez le stockage par un alias de `Phil\CarpoolBundle\Domain\Contract\CarpoolRepository` vers votre propre service.

### Les noms

Un exemple, où `MemberRepository` est à vous :

```php
namespace App\Carpool;

use App\Repository\MemberRepository;
use Phil\CarpoolBundle\Application\Contract\MemberDirectory;

final readonly class MemberNames implements MemberDirectory
{
    public function __construct(private MemberRepository $members)
    {
    }

    public function names(array $members): array
    {
        $names = [];

        foreach ($this->members->findBy(['id' => $members]) as $member) {
            $names[$member->id] = $member->displayName;
        }

        return $names;
    }
}
```

## Les événements

Émis par le répartiteur PSR-14 une fois le changement écrit, dans `Phil\CarpoolBundle\Domain\Event`. Ils ne portent que
des identifiants.

| Événement | Identifiants |
|---|---|
| `RideOffered` | `event`, `ride` |
| `RideChanged` | `event`, `ride`, `passengers` acceptés |
| `RideCancelled` | `event`, `ride`, `driver`, `passengers` acceptés, en attente d'une réponse ou à qui une place est proposée |
| `SeatRequested` | `event`, `ride`, `request`, `driver` |
| `SeatProposed`, `SeatAccepted` | `event`, `ride`, `request`, `passenger` |
| `SeatDeclined` | `event`, `ride`, `request`, `passenger`, et `wasAccepted` |
| `SeatWithdrawn` | `event`, `ride`, `request`, `driver`, et `wasAccepted` |
| `PassengerWaiting` | `event`, `waiting` |

## Les notifications

Avec `phil/notifications-bundle`, déclarez les types à envoyer ; un type non déclaré n'envoie rien :

```yaml
# config/packages/phil_notifications.yaml
phil_notifications:
    types:
        carpool.seat_requested: { channels: [site, email] }
        carpool.seat_proposed: { channels: [site, email] }
        carpool.seat_accepted: { channels: [site, email] }
        carpool.seat_declined: { channels: [site, email] }
        carpool.seat_withdrawn: { channels: [site, email] }
        carpool.ride_changed: { channels: [site, email] }
        carpool.ride_cancelled: { channels: [site, email] }
```

Une notification porte sur le trajet, `carpool_ride`, ou sur l'événement quand le trajet est annulé, `carpool_event`.
`CarpoolSubjects` donne son libellé et sa page. Les pages de `phil/notifications-bundle` exigent son option
`current_recipient` : donnez l'identifiant que connaît le covoiturage. Les membres ont besoin d'[identifiants
stables](privacy.md#les-membres-qui-se-sont-bloqués). Ce qu'elle dit se trouve dans les gabarits du type, que vous
écrivez.

## Les gabarits

Les pages héritent du gabarit que nomme `layout`, qui définit les blocs `title` et `content`. Pour changer une page,
copiez son gabarit dans `templates/bundles/PhilCarpoolBundle/` : chacun commence par la liste de ses variables. Tout ce
qu'écrit une personne est échappé : n'y ajoutez jamais `|raw`.

Les phrases sont dans le domaine `phil_carpool`.

## La feuille de style

La mise en page du bundle n'a aucun style écrit dans la page, qui respecte donc une politique de sécurité du contenu
stricte. Elle charge `bundles/philcarpool/carpool.css`, que `bin/console assets:install` publie et qu'AssetMapper sert
aussi, et suit le thème clair ou sombre de la personne. Une mise en page de l'application peut charger la même feuille :
ses règles s'appliquent dans un élément de la classe `phil-carpool`.
