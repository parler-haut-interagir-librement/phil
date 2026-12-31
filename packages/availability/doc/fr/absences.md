<!-- phil-dev source-sha256=33e33f46c5faf1418ea29298391109bf122abc6bcf7927b4421132a22c2a25e8 -->
# Absences

Une `Absence` est une période où une personne ou une ressource ne prend aucune réservation, quelle que soit sa capacité.
Il n'y a pas d'absence partielle : pour fermer deux tables sur huit, faites de chaque table une ressource.

```php
use Phil\Availability\Absence;
use Phil\Availability\AbsenceReason;
use Phil\Availability\CalendarDays;

$absence = new Absence(
    'a-1',
    'ana',
    CalendarDays::interval('2027-03-01', '2027-03-05', new DateTimeZone('America/Toronto')),
    AbsenceReason::Sickness,
    publicNote: 'Back on March 8. Ben answers meanwhile.',
    privateNote: 'Move the Thursday workshop.',
    forwardTo: 'ben',
);
```

`CalendarDays::interval()` va du minuit du premier jour à la fin du dernier. Pour quelques heures, donnez un
`Phil\Reservation\Interval`. Un identifiant fait de 1 à 255 octets ; une note est un texte brut de 1 à 1000 caractères,
à échapper là où il s'affiche.

## Ce que lit un visiteur

`forVisitors()` donne une `PublicAbsence` : la période, la note publique, et le motif seulement quand `showsReason` est
vrai. La note privée n'y est jamais. Un motif peut toucher à la santé d'une personne : laissez `showsReason` à faux, sauf
si elle a choisi de le montrer.

Les valeurs d'`AbsenceReason` sont stables : `unspecified`, `vacation`, `travel`, `sickness`, `leave`, `training`,
`maintenance` et `other`. La bibliothèque n'écrit aucun message : l'application les traduit.

Une absence est une donnée personnelle, et son motif peut toucher à la santé. La bibliothèque n'enregistre rien : quand
une personne demande ses données ou leur effacement, l'application exporte ou efface ses absences, et la retire du
`forwardTo` des autres.

## Renvoi

`Forwarder::answer()` dit qui prend une réservation demandée à une ressource :

```php
use Phil\Availability\AbsenceList;
use Phil\Availability\Forwarder;

$answer = new Forwarder(new AbsenceList($absence))->answer('ana', $asked);

$answer->isAbsent();    // whether ana is away at some moment of the span
$answer->takenBy;       // 'ben', 'ana' when she is there, null when nobody takes it
$answer->forVisitors(); // the absences of ana, as a visitor reads them
```

- Une absence qui chevauche la période d'une minute la renvoie en entier.
- Quand la ressource de renvoi est absente elle aussi, son absence est suivie à son tour, jusqu'à 10 ressources. Une
  chaîne qui revient à une ressource déjà demandée ne mène à personne.
- De plusieurs absences qui chevauchent la période, la première qui renvoie est suivie.
- Seules les absences sont lues. Vérifiez la ressource trouvée avec son propre `Bookable`, pour ses heures, ses règles et
  ses réservations.

`absences` et `path` sont pour l'équipe : ils contiennent les notes privées, et disent qui d'autre est absent.

Les absences viennent du port `AbsenceBook`. `AbsenceList` les garde en mémoire ; une application qui les garde dans une
base de données implémente le port par une requête sur la ressource et les deux bornes.

## Réservations déjà acceptées

Une absence n'annule rien. `OverlapAlert` nomme les réservations acceptées qu'elle chevauche, pour que quelqu'un les
déplace, les renvoie ou les annule :

```php
use Phil\Availability\OverlapAlert;

$alert = OverlapAlert::of($absence, $acceptedBookings);

if (null !== $alert) {
    $alert->bookingIds(); // by start
}
```

Passez les réservations acceptées de la ressource pendant l'absence. Quand une absence change, passez l'ancienne dans
`before` : seules les réservations qu'elle ne chevauchait pas encore sont nommées.

```php
$alert = OverlapAlert::of($longer, $acceptedBookings, before: $absence);
```
