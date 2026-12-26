<!-- phil-dev source-sha256=361a503493f09e9c31ea1182e9773469613be73ee109f3c4227f4f7cf3a4290b -->
# phil/booking-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/booking-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/booking-bundle)

**Rendez-vous sur phil/reservation-bundle : durées, politiques d'annulation, frais d'absence et plans de salles.**

phil/booking-bundle est un bundle Symfony. Son API peut encore changer avant la 1.0.

Un rendez-vous est une réservation d'une unité d'une ressource — le temps d'une personne, un bureau, une table de
jeu — tenue par `phil/reservation-bundle`, qui la vérifie contre les heures, les tampons, le préavis et la grille de
la ressource, verrouille la ressource pendant la réservation et envoie les rappels. Ce bundle ajoute ce qui en fait un
rendez-vous : les types qu'une application offre, chacun avec les durées qu'il permet (une consultation de 30 ou de
60 minutes) et une politique d'annulation déclarée, affichée et appliquée — un préavis, des frais pour une annulation
plus tardive, des frais d'absence, et si un rendez-vous réservé peut être déplacé. Les frais vont au côté commerce de
l'application par un port, avec une clé d'idempotence, et jamais quand l'organisateur annule. Une
[page de réservation](doc/fr/page.md), que d'autres sites peuvent encadrer, s'active au besoin.

Pour qui planifie une convention, deux calculs lisent un programme de séances : où les salles interchangeables
prévues ne suffisent pas, et combien de temps chaque salle est prise, chaque minute comptée une fois, quel que soit le
nombre d'engagements qui la partagent.

## État

| Partie | État |
|---|---|
| Types de rendez-vous : durées offertes, pas des départs, politique d'annulation, lus dans `phil_booking.appointment_types` | Implémenté et testé |
| `Appointments` : départs libres, réservation, retenue, déplacement avant le préavis, annulation, absences | Implémenté et testé |
| Frais d'annulation tardive et d'absence envoyés par le port `AppointmentCharges`, jamais pour l'organisateur | Implémenté et testé |
| `RoomShortage` : les plages où les séances demandent plus de salles que prévu, avec les séances en cause | Implémenté et testé |
| `RoomOccupancy` : le temps où chaque salle est prise, chevauchements comptés une fois, avec la durée de chaque engagement | Implémenté et testé |
| Départs hors du pas du type refusés, et absences par le port `AwayPeriods` | Implémenté et testé |
| La page de réservation, intégrable, avec sa confirmation, son fichier `.ics`, le déplacement et l'annulation, sans JavaScript, en anglais et en français | Implémenté et testé |
| Liens privés, heures proposées, dépôts, séances prépayées, questions de `phil/forms-bundle` | Implémenté et testé |
| Le stockage sur MySQL 8.4 et PostgreSQL 17 | Implémenté et testé |
| La recette Flex : le bundle, sa configuration avec la page active, ses routes | Implémenté et testé |
| Équipes et tourniquet, pont vers les sondages de dates | Prévu |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Prérequis et installation. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Utilisation](doc/fr/usage.md) | Réserver, déplacer, annuler et manquer un rendez-vous ; les frais ; les programmes de salles. |
| [La page de réservation](doc/fr/page.md) | La page, son intégration, les liens privés, les heures proposées, les dépôts, les forfaits et les questions. |
| [Points d'extension](doc/fr/extension-points.md) | Les services à remplacer, les étiquettes à compléter, et quand ils sont stables. |
| [Tests](doc/fr/testing.md) | Les tests du bundle, sa cible de fuzz et son seuil de mutation. |
| [Référence](doc/fr/reference.md) | Chaque classe et service du bundle. |

## Démarrage rapide

```php
// config/bundles.php
Phil\ReservationBundle\PhilReservationBundle::class => ['all' => true],
Phil\BookingBundle\PhilBookingBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_booking.yaml
phil_booking:
    appointment_types:
        consultation:
            resource: '%env(COACH_RESOURCE_ID)%'
            durations: [30, 60]
            cancellation:
                notice: 1440
                late_fee: '25.00'
                no_show_fee: '40.00'
```

```php
use Phil\BookingBundle\Application\Appointments;

$slots = $appointments->slots('consultation', new DateTimeImmutable('2026-12-10 09:00'), new DateTimeImmutable('2026-12-10 17:00'));
$appointment = $appointments->book('consultation', $slots[0]->start, holder: $user->id());
$charge = $appointments->cancel('consultation', $appointment->id); // the late fee, past the notice
```

## Prérequis

PHP 8.5 ou une version plus récente, et Symfony 8.2 ou une version plus récente, avec `phil/reservation-bundle`
configuré.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
