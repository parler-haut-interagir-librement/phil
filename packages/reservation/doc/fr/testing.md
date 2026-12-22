<!-- phil-dev source-sha256=ee6d79ae33d761fc996744e985a2d9767ca607abca1bbc2f1963d3727a7cd1a0 -->
# Tests

| Domaine | Ce qui est couvert |
|---|---|
| `Interval`, `Booking`, `BookingRequest`, `Decision` | Leurs valeurs, chaque refus, les plages qui se touchent |
| Règles | Chaque règle à ses bornes, sur l'horloge de la ressource |
| Disponibilité | Heures hebdomadaires, plages de part et d'autre de minuit, jours fermés, changements d'heure, la borne en jours |
| `Bookable` et `LoadProfile` | Capacité, marges, réservations remplacées, raisons dans l'ordre, créneaux par pas, quantité, règles et bornes |
| `ReminderSchedule` | Décalages, moments, rappel dû, rappels dépassés, bornes |

Infection tient la bibliothèque à 100 % de mutants tués.

```sh
vendor/bin/phpunit packages/reservation/tests
```

## Bancs d'essai

Les bancs d'essai de `tests/Benchmark` mesurent la vérification d'une demande et la liste des créneaux d'une
semaine parmi des centaines de réservations. À partir de la racine du monodépôt :

```sh
composer bench -- packages/reservation/tests/Benchmark
```
