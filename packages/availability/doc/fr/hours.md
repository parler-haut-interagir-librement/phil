<!-- phil-dev source-sha256=ee1e0c70e2c2c8689649890ee68605a52e613197cba21fffeb199375dbfd9f31 -->
# Heures

`ResourceAvailability` implémente le port `Availability` de `phil/reservation`. Donnée à un `Bookable`, elle fait refuser
ce qui tombe en dehors avec le code `unavailable`, et `slots()` n'y offre rien.

```php
use Phil\Availability\DateException;
use Phil\Availability\Holidays\Holiday;
use Phil\Availability\Holidays\HolidayCalendar;
use Phil\Availability\ResourceAvailability;
use Phil\Reservation\Availability\WeeklyAvailability;
use Phil\Reservation\Bookable;

$zone = new DateTimeZone('America/Toronto');
$office = [[540, 1020]]; // 9:00 to 17:00

$availability = new ResourceAvailability(
    new WeeklyAvailability([1 => $office, 2 => $office, 3 => $office, 4 => $office, 5 => $office], $zone),
    $zone,
    new HolidayCalendar([new Holiday('canada-day', 'Canada Day', '2027-07-01')]),
    [
        DateException::closed('2027-12-24'),
        new DateException('2027-07-03', [[600, 960]]), // a Saturday, 10:00 to 16:00
    ],
    $absencesOfTheResource,
);

$bookable = new Bookable(availability: $availability, timezone: $zone);
```

## L'ordre

1. Les heures habituelles, de n'importe quelle `Availability`.
2. Un jour férié ferme ses journées.
3. Une `DateException` remplace les heures de sa journée, et l'emporte sur un jour férié : c'est ainsi qu'une ressource
   ouvre un jour férié.
4. Les absences sont retirées en dernier. Rien ne les rouvre.

## Une journée qui a ses propres heures

Les plages sont en minutes depuis minuit. Elles commencent dans la journée et finissent au plus tard à 2880, le minuit
qui termine le lendemain : `[1200, 1560]` va de 20 h à 2 h, quelles que soient les heures du lendemain. Des heures
habituelles qui passent minuit sont coupées aux minuits de la journée remplacée.

Les heures sont lues sur l'horloge donnée : prenez celle des heures habituelles. Un jour de changement d'heure, une heure
qui n'existe pas est lue comme l'heure d'après le changement.

Une période qui n'est pas entre les années 1001 et 9997 n'est jamais ouverte, quelles que soient les heures habituelles.

## Quelles absences passer

Passez celles de la ressource seulement, au moins sur la période lue :

```php
$absences = $book->during('ana', $period);
```

## Dire pourquoi

`holidaysDuring()` donne les jours fériés qui ferment une journée d'une période, et `absencesDuring()` les absences qui
la chevauchent, comme les lit un visiteur :

```php
$decision = $bookable->check($request, $bookings);

if ($decision->has(ViolationCode::Unavailable)) {
    $holidays = $availability->holidaysDuring($request->interval);
    $absences = $availability->absencesDuring($request->interval);
}
```
