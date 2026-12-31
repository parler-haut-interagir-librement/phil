<!-- phil-dev source-sha256=f3d2fd0d249411da56084ea64f00671bbbcf32b9f0ca3bcdeb2746f484942ebf -->
# phil/availability

**Absences avec transfert vers une autre ressource, exceptions de dates et jours fériés importés depuis une URL ICS.**

phil/availability dit quand une personne, une salle ou un appareil ne prend aucune réservation, et qui prend sa place.
Une absence a une période, un motif, une note pour les visiteurs et une autre pour l'équipe, et peut renvoyer à une autre
ressource les réservations demandées pendant ce temps. Une nouvelle absence nomme les réservations déjà acceptées qu'elle
chevauche. Une journée peut avoir ses propres heures, et les jours fériés ferment une ressource, calculés par un almanach
ou relus chaque jour d'un calendrier publié.

C'est une bibliothèque PHP bâtie sur [phil/reservation](https://github.com/parler-haut-interagir-librement/reservation),
qui décide si une réservation tient. Elle n'enregistre rien : l'application garde les absences et les flux.

## État

| Partie | État |
|---|---|
| `Absence`, `Forwarder`, `OverlapAlert` : absences, renvoi, alertes | Implémenté et testé |
| `ResourceAvailability`, `DateException` : les heures d'une ressource | Implémenté et testé |
| `HolidayCalendar`, `AlmanacHolidays` : jours fériés, calculés ou donnés | Implémenté et testé |
| `FeedRefresher`, `HolidayExpander` : flux lus chaque jour, derniers jours fériés gardés | Implémenté et testé |
| Lire une adresse iCalendar | Implémenté et testé, avec `phil/calendar-import` : [Jours fériés](doc/fr/holidays.md#lire-une-adresse-icalendar) |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis et l'installation. |
| [Absences](doc/fr/absences.md) | Les motifs, les notes, le renvoi, les alertes, ce que lit un visiteur. |
| [Heures](doc/fr/hours.md) | Les heures d'une ressource : jours fériés, journées qui ont leurs heures, absences. |
| [Jours fériés](doc/fr/holidays.md) | D'un almanach ou d'un flux, la relecture quotidienne, les jours fériés travaillés. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'une application peut remplacer ou ajouter, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du paquet, et tester une application. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/availability
```

```php
use Phil\Availability\Absence;
use Phil\Availability\AbsenceList;
use Phil\Availability\AbsenceReason;
use Phil\Availability\CalendarDays;
use Phil\Availability\Forwarder;
use Phil\Reservation\Interval;

$zone = new DateTimeZone('America/Toronto');
$absences = new AbsenceList(new Absence(
    'a-1',
    'ana',
    CalendarDays::interval('2027-03-01', '2027-03-05', $zone),
    AbsenceReason::Vacation,
    publicNote: 'Back on March 8. Ben answers meanwhile.',
    forwardTo: 'ben',
));
$tuesday = new Interval(new DateTimeImmutable('2027-03-02 10:00', $zone), new DateTimeImmutable('2027-03-02 11:00', $zone));

$answer = new Forwarder($absences)->answer('ana', $tuesday);

$answer->takenBy;                  // 'ben'
$answer->forVisitors()[0]->note;   // 'Back on March 8. Ben answers meanwhile.'
$answer->forVisitors()[0]->reason; // null: the reason stays with the team unless `showsReason` is true
```

## Prérequis

PHP 8.5 ou une version plus récente, avec `ext-mbstring`.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
