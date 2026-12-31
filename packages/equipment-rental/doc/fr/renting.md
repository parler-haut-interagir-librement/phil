<!-- phil-dev source-sha256=5481e3ecd8175bb443c1d11a98926378ccac7bc64133f8259b1ee5421b746f44 -->
# Louer

## Le comptoir et ses règles

```php
use Phil\EquipmentRental\RentalShop;
use Phil\Reservation\Availability\WeeklyAvailability;
use Phil\Reservation\Rule\DurationLimits;

$weekday = [[540, 1020]]; // 9:00 to 17:00, in minutes from midnight
$shop = new RentalShop(
    $zone,
    new WeeklyAvailability([1 => $weekday, 2 => $weekday, 3 => $weekday, 4 => $weekday, 5 => $weekday], $zone),
    [new DurationLimits(60, 14 * 1440)],
);
```

Les heures du comptoir s'appliquent au début et à la fin d'une location, pas à ce qui se trouve entre les deux : ce qui
est pris le vendredi revient le lundi. Les règles sont celles de `phil/reservation`, ou celles de l'application. Une
location ne commence jamais dans le passé, sauf les cinq minutes qu'il faut pour remplir un formulaire au comptoir. Elle
dure 366 jours au plus.

`WeeklyAvailability` se lit sur 1 000 jours au plus.

## Ce qui est libre

```php
$answer = $availability->answer('microphones', $interval, 3);

$answer->isEnough(); // false
$answer->free;       // 2
$answer->next;       // the first span as long with three microphones, or null
```

La prochaine période se cherche à partir du début demandé, sur 90 jours par défaut et 180 au plus, parmi les débuts
proposés : chaque heure, à moins que `step` en décide autrement. Elle respecte les heures du comptoir et les règles.

| Méthode | Donne |
|---|---|
| `free($equipment, $interval)` | Les pièces libres pendant toute la période |
| `freeKits($kit, $interval)` | Le nombre de lots que permet la partie la plus rare |
| `next($selection, $interval)` | La première période où tout ce qui est choisi est libre ensemble |
| `check($selection, $interval)` | Un `RentalDecision` avec chaque raison d'un refus |

`answer()` ne compte que les pièces : `free` peut suffire alors que le comptoir est fermé, et `next` est alors une autre
période.

## Le calendrier

```php
foreach ($availability->occupations('projectors', $month) as $occupation) {
    $occupation->kind;     // Preparation, Rented or Turnaround
    $occupation->interval;
    $occupation->quantity;
}

foreach ($availability->days('projectors', $month) as $day) {
    // $day->date, $day->rented, $day->turnaround, $day->free, $day->missing
}
```

Le temps de remise en état se distingue de la location : montrez-le autrement que par la seule couleur, et ne le
facturez pas.

Une occupation porte l'identifiant de sa location : gardez-le pour l'équipe.

## Les jours facturés

```php
use Phil\EquipmentRental\DayCount;
use Phil\Reservation\Interval;

// From Friday at 18:00 to Monday at 9:00.
$weekend = new Interval(new DateTimeImmutable('2027-03-05 18:00', $zone), new DateTimeImmutable('2027-03-08 09:00', $zone));

new RentalShop($zone)->billedDays($weekend);                                      // 4
new RentalShop($zone, dayCount: DayCount::TwentyFourHours)->billedDays($weekend); // 3
new RentalShop($zone)->calendarDays($weekend); // ['2027-03-05', '2027-03-06', '2027-03-07', '2027-03-08']
```

Le comptoir choisit comment ses jours se comptent, pour tous ses équipements :

| `DayCount` | Compte |
|---|---|
| `Calendar`, par défaut | Chaque jour du calendrier que touche la location, le premier et le dernier compris |
| `TwentyFourHours` | Chaque tranche de 24 heures entamée depuis le début de la location |

L'écart se voit même sur une nuit : de 20 h à 8 h le lendemain, le calendrier compte deux jours, et les tranches de 24
heures un seul. Une location qui finit à minuit ne touche pas le jour qui commence.

Les 24 heures sont du temps écoulé, comme pour les frais de retard. Quand l'heure recule, du samedi 10 h au dimanche
10 h il y a 25 heures, donc deux jours ; quand elle avance, il y en a 23, et un jour dure jusqu'à 11 h. Le calendrier
compte deux jours dans les deux cas.

La bibliothèque ne fixe aucun prix : l'application multiplie par `billedDays()`, ou consulte sa liste de prix. Quand un
jour a son propre prix, `calendarDays()` donne les dates, quel que soit le choix du comptoir. La bibliothèque ne garde
pas le nombre de jours : gardez le prix convenu avec la location, pour qu'un autre choix plus tard ne le change pas.

## Réserver

```php
use Phil\EquipmentRental\Exception\RentalRefused;

try {
    $rental = $desk->hold($selection, $interval, 'account-7', 'order-42');
} catch (RentalRefused $refused) {
    foreach ($refused->decision->refusals as $refusal) {
        // $refusal->equipment, null when the whole rental is refused
        // $refusal->violation->code and ->parameters, to translate
    }
}

$desk->confirm($rental->id);
```

`hold()` retient les pièces pendant la durée prévue, 30 minutes par défaut ; `book()` réserve tout de suite. Tous les
équipements sont réservés, ou aucun. Une retenue expirée se confirme encore si ses pièces sont libres.

Les raisons sont celles de `phil/reservation` : `ViolationCode::Full` avec les pièces libres (`free`), `Quantity` avec
le nombre offert (`max`), `Unavailable` quand le comptoir est fermé. Dans une application Symfony,
`phil/reservation-bundle` a leurs messages en français et en anglais.

Le détenteur est un identifiant que donne l'application, jamais un nom ni une adresse courriel. Seule la forme du
troisième argument est vérifiée : c'est à l'application de décider, avant d'appeler la bibliothèque, si cette personne
peut louer ou voir cette location.

## Changer

```php
$desk->reschedule($rental->id, $other);                              // another span
$desk->reschedule($rental->id, $interval, Selection::of('chairs', 30)); // other equipments
$desk->cancel($rental->id);
```

Un changement est vérifié comme une nouvelle location, sans compter celle qu'il remplace. Les nouveaux équipements
viennent aux conditions du jour. Si un dépôt est retenu, libérez-le avant de changer les équipements.

Une retenue expirée se déplace aussi, mais reste expirée jusqu'à `confirm()`.

Une fois la location partie, seule sa fin change. La personne garde l'équipement plus longtemps si aucune autre location
n'attend les pièces encore sorties, même quand une perte ou un bris en a laissé moins depuis. Les heures du comptoir et
les règles s'appliquent à la nouvelle fin, sauf celles que la location ne suivait déjà pas : l'accessoire d'une salle
ouverte le soir se prolonge même si le comptoir est fermé. `$availability->extension($rental, $interval)` répond pour
les pièces seulement, sans rien changer.

## Les accessoires d'une salle

Avec `phil/reservation-bundle`, la salle est une `BookableResource` et sa réservation donne la référence :

```php
$reservation = $reservations->hold($room->id, $start, $end, holder: 'account-7');

try {
    $desk->bookAccessories($room->id, $reservation->id, $reservation->interval(), 'account-7', ['microphones'], hold: true);
} catch (RentalRefused $refused) {
    $reservations->cancel($reservation->id);

    throw $refused;
}
```

Deux écouteurs leur font ensuite suivre la salle :

```php
use Phil\EquipmentRental\RentalDesk;
use Phil\ReservationBundle\Domain\Event\ReservationCancelled;
use Phil\ReservationBundle\Domain\Event\ReservationConfirmed;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

final readonly class RoomAccessories
{
    public function __construct(
        private RentalDesk $desk,
    ) {
    }

    #[AsEventListener]
    public function confirm(ReservationConfirmed $event): void
    {
        $this->desk->confirmFor($event->reservationId);
    }

    #[AsEventListener]
    public function cancel(ReservationCancelled $event): void
    {
        $this->desk->cancelFor($event->reservationId);
    }
}
```

Une salle expirée ne demande aucun écouteur : la retenue de ses accessoires expire d'elle-même, et `confirmFor()` les
reprend si la salle est tout de même confirmée plus tard. Si leurs pièces sont prises entre-temps, la méthode lève
`RentalRefused` une fois la salle confirmée, et l'application prévient l'équipe : retenez les accessoires, par le
`holdMinutes` du `RentalShop`, au moins aussi longtemps que la salle.

Pour déplacer la salle, appelez d'abord `rescheduleFor()` : la méthode lève une exception si un accessoire n'est pas
libre au nouveau moment, et la salle n'a pas encore bougé. Si la salle est ensuite refusée, remettez les accessoires où
ils étaient.

```php
use Phil\Reservation\Exception\ReservationException;

$former = $reservation->interval();
$desk->rescheduleFor($reservation->id, $new);

try {
    $reservations->reschedule($reservation->id, $new->start, $new->end);
} catch (ReservationException $exception) { // refused, or expired in the meantime
    $desk->rescheduleFor($reservation->id, $former);

    throw $exception;
}
```

Les accessoires suivent les heures de la salle, pas celles du comptoir. Demandés deux fois avec la même réservation, la
même période et le même choix, ils ne sont réservés qu'une fois ; redemandés sans `hold`, ceux encore retenus sont
confirmés. Ceux qui sont déjà remis ne sont ni déplacés ni annulés : ils restent sortis jusqu'à ce que le comptoir les
reprenne.

## Oublier

```php
$forgotten = $desk->forget(new DateTimeImmutable('-1 year'));
```

La méthode retire les locations fermées avant ce moment, au plus tard il y a 30 jours, une fois leur dépôt et leurs
frais de retard réglés, et les rend pour que l'application efface leurs photos. Le journal de la réserve garde ses
mouvements, avec l'identifiant de la location et les notes : n'écrivez aucun renseignement personnel dans une note.

La bibliothèque ne cherche aucune location par son détenteur. Pour montrer, exporter ou effacer ce qui est gardé d'une
personne, l'application lit sa propre table des locations avec cet identifiant.
