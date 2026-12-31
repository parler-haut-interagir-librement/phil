<!-- phil-dev source-sha256=a22eb256d7af3a11405486a7860c1ae1220adbdd3f73cb6d2ca8ae5126f222c4 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/availability` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.0-alpha.

### Ajouté

- `Absence` et `AbsenceReason` : une période où une personne ou une ressource ne prend aucune réservation, avec une note
  pour les visiteurs, une autre pour l'équipe, et un motif montré seulement sur demande.
- `Forwarder` : qui prend une réservation demandée à une ressource absente, d'une absence à la suivante, sans tourner en
  rond.
- `OverlapAlert` : les réservations déjà acceptées qu'une absence nouvelle ou changée chevauche.
- `ResourceAvailability` et `DateException` : les heures habituelles d'une ressource, fermée les jours fériés, remplacées
  certains jours, moins ses absences, pour le `Bookable` de `phil/reservation`.
- `HolidayCalendar` et `AlmanacHolidays` : des jours fériés calculés par `phil/almanac` ou donnés, moins ceux travaillés.
- `FeedRefresher`, `DailyRefresh` et `HolidayExpander` : des flux de jours fériés lus chaque jour à heure fixe, les
  derniers jours fériés gardés quand l'un échoue.
- `CalendarImportHolidays` : lit une adresse iCalendar avec `phil/calendar-import`, quand il est installé ;
  `FeedProblem` dit pourquoi un flux n'a donné aucun jour férié, sans son adresse.
- Les ports `AbsenceBook`, `HolidaySource` et `FeedStateStore`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
