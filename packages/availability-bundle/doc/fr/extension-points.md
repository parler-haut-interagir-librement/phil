<!-- phil-dev source-sha256=93e842324e206d53f223265420e513c436def9fcadc6d325cbac0cab383e8ca1 -->
# Points d'extension

## Les ports

Mettez un alias vers le vôtre pour remplacer celui du bundle.

| Port | Ce qu'il dit | Par défaut |
|---|---|---|
| `Application\Contract\CurrentPerson` | Qui lit la page | L'identifiant d'utilisateur du jeton de sécurité |
| `Application\Contract\ResourcePeople` | Quelle personne est quelle ressource | La page de la ressource |
| `Phil\Availability\Contract\HolidaySource` | Comment un flux est lu | `phil/calendar-import` |
| `Application\Contract\ComputedHolidays` | Des jours fériés calculés plutôt que lus | `phil/almanac-bundle`, quand il est activé |

```php
namespace App\Availability;

use Phil\AvailabilityBundle\Application\Contract\CurrentPerson;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

#[AsAlias(CurrentPerson::class)]
final readonly class Employee implements CurrentPerson
{
    public function __construct(private Badges $badges) {}

    public function current(): ?string
    {
        return $this->badges->numberOfTheReader();
    }
}
```

Un `HolidaySource` en échec lance `HolidaySourceFailed` avec un mot court, jamais l'adresse : le message est gardé.

## Les événements

| Événement | Quand |
|---|---|
| `AbsenceRecorded`, `AbsenceChanged`, `AbsenceRemoved` | Après l'écriture du changement. |
| `ReservationsOverlapped` | Une absence inscrite ou allongée rencontre des réservations déjà faites : leurs identifiants. |
| `HolidayFeedFailed` | Un flux n'a pas pu être lu, avec le nombre de fois de suite. |

Ils portent des identifiants seulement. C'est l'endroit où prévenir l'équipe, ou les gens dont la réservation doit bouger.

## Les droits

`AvailabilityVoter::MANAGE` et `AvailabilityVoter::OWN`, le second avec l'identifiant d'une ressource ou seul. Un autre voter
peut aussi les accorder.

## Les gabarits

Réglez `layout` pour mettre les pages dans la mise en page de l'application, ou remplacez-en une dans
`templates/bundles/PhilAvailabilityBundle/`. `_notice.html.twig` est le message à un visiteur.
