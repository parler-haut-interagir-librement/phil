<!-- phil-dev source-sha256=85cd62111c854c723ecd48e1fc527a30e9e01db61b66f4d3c3e11a61f6e790e2 -->
# Utilisation

## Types de rendez-vous

Un type nomme la ressource de `phil/reservation-bundle` que prennent ses rendez-vous, les durées qu'il offre, le pas
des départs qu'il liste et sa politique d'annulation. La ressource garde ses heures, ses tampons, le préavis qu'une
nouvelle réservation demande et sa grille de départs ; le type garde ce que choisit la personne qui réserve et ce que
coûte une annulation.

```php
use Phil\BookingBundle\Application\AppointmentTypes;
use Phil\BookingBundle\Domain\ValueObject\{AppointmentType, CancellationPolicy};
use Phil\Money\{Currency, Money};

$cad = Currency::of('CAD');
$types = new AppointmentTypes(
    new AppointmentType('consultation', $coach->id, [30, 60], new CancellationPolicy(
        noticeMinutes: 1440,
        lateCancellationFee: Money::of(2500, $cad),
        noShowFee: Money::of(4000, $cad),
    )),
    new AppointmentType('visite', $room->id, [60], new CancellationPolicy(60, reschedulable: false)),
    new AppointmentType('atelier', $room->id, [60], step: 15),
);
```

Dans une application Symfony, les types viennent de `phil_booking.appointment_types` ; voir la
[configuration](configuration.md).

## Réserver

`slots()` liste les départs libres d'une période pour une durée que le type offre, la première quand aucune n'est
demandée. Les départs suivent le pas du type depuis minuit à l'heure de la ressource, ou la durée demandée quand le
type n'en a pas : un atelier de 60 minutes au pas de 15 part à 9 h, 9 h 15 et 9 h 30, une consultation de 30 minutes
sans pas à 9 h et 9 h 30. Un départ du pas qui ne tombe pas sur la grille propre de la ressource reste écarté.
`book()` réserve un rendez-vous tout de suite ; `hold()` le retient le temps de retenue de la ressource,
pendant qu'il est payé ou confirmé, et `Reservations::confirm()` de `phil/reservation-bundle` le réserve. Les deux
passent par `Reservations` : le verrou de la ressource, ses règles et ses conflits s'appliquent, et un départ déjà pris
lève `ReservationRefused` avec ses raisons.

```php
$slots = $appointments->slots('consultation', $from, $until, minutes: 60);
$appointment = $appointments->book('consultation', $slots[0]->start, 60, holder: $user->id());
```

Une durée que le type n'offre pas, ou un départ hors du pas du type, lève `AppointmentRefused` avant que la ressource
soit consultée. Le pas se compte depuis minuit et n'a pas à diviser la journée.

## Absences et jours fériés

Le service nommé dans `phil_booking.away_periods` implémente `AwayPeriods` et rend les périodes où une ressource est
absente. Leurs départs ne sont pas listés, et `book()`, `hold()` et `reschedule()` les refusent ; le `away` de
l'exception porte la période, dont la `publicNote`, s'il y en a une, peut être montrée.

```php
use Phil\BookingBundle\Application\Contract\AwayPeriods;
use Phil\BookingBundle\Domain\ValueObject\AwayPeriod;
use Phil\Reservation\Interval;

final readonly class Holidays implements AwayPeriods
{
    public function during(string $resourceId, Interval $period): array
    {
        $closed = new Interval(new DateTimeImmutable('2027-01-01 00:00'), new DateTimeImmutable('2027-01-02 00:00'));

        return $closed->overlaps($period) ? [new AwayPeriod($closed, 'Closed for New Year')] : [];
    }
}
```

## Déplacer

`reschedule()` déplace un rendez-vous vers un autre départ, sa durée gardée, tant que son préavis le permet : passé
celui-ci, ou pour un type qu'on ne déplace plus une fois réservé, il lève `AppointmentRefused`. La ressource vérifie
le nouveau départ comme une nouvelle demande, sans le rendez-vous lui-même.

## Annulations et absences

La politique est déclarée avec le type, pour être affichée avant la réservation, et appliquée telle que déclarée :
aucuns frais ne sont prélevés qu'elle ne nomme pas.

| Événement | Frais |
|---|---|
| Annulé par le titulaire à temps — jusqu'à la dernière seconde du préavis | Aucuns |
| Annulé par le titulaire passé le préavis | `lateCancellationFee`, si déclarés |
| Annulé par l'organisateur (`byOrganiser: true`), à tout moment | Aucuns |
| Une retenue annulée, à tout moment | Aucuns : rien n'était réservé |
| `noShow()` une fois le rendez-vous commencé | `noShowFee`, si déclarés |

`cancel()` et `noShow()` rendent la `Charge` due, ou `null`, et l'envoient au service `AppointmentCharges` quand il
est configuré. Une absence garde les unités du rendez-vous : le temps qu'il tenait est passé. `noShow()` refuse une
retenue et un rendez-vous qui n'a pas commencé.

## Programmes de salles

Deux calculs lisent un programme de séances donné en objets `Phil\Reservation\Booking` : un identifiant, un
intervalle et les salles qu'il prend. Une séance qui finit à 14 h libère sa salle à 14 h, et une salle est prise pour
prête de nouveau aussitôt.

`RoomShortage` compare les salles interchangeables prévues aux séances tenues en même temps. Avec deux salles, un
atelier de 13 h à 14 h, un autre de 13 h 30 à 14 h 30 et un troisième de 13 h 50 à 14 h 10, il manque une salle de
13 h 50 à 14 h, et les trois ateliers sont en cause ; déplacé à 14 h, le troisième laisse deux salles suffire.

```php
use Phil\BookingBundle\Domain\Planning\RoomShortage;

RoomShortage::needed($sessions);           // 3
new RoomShortage(2)->find($sessions);      // [Shortage(13:50–14:00, missing: 1, sessions: [a, b, c])]
```

`RoomOccupancy` donne le temps où chaque salle est prise, chaque minute comptée une fois, quel que soit le nombre
d'engagements qui la partagent, avec la durée propre de chaque engagement à côté. Un atelier de 10 h à 11 h et une
présence technique de 10 h 45 à 11 h 15 dans la même salle la prennent 75 minutes ; déplacée dans une autre salle, la
présence technique y compte ses 30 minutes.

```php
use Phil\BookingBundle\Domain\Planning\RoomOccupancy;

$times = RoomOccupancy::of(['salle-a' => [$workshop, $technician]]);
$times[0]->minutes();     // 75
$times[0]->engagements;   // ['atelier' => 3600, 'technique' => 1800], in seconds
```
