<!-- phil-dev source-sha256=58bb0eadf0e6d576f713a8d4e4395d1a754d2f9cc406fda8026613e777ca452a -->
# Référence

Chaque type public du paquet, avec son rôle. Ceux de l'espace de noms `Internal` ne font pas partie de l'API.

## Absences

| Type | Rôle |
|---|---|
| `Absence` | Une période où une ressource ne prend aucune réservation : motif, notes, renvoi |
| `AbsenceReason` | Les motifs, avec des valeurs de chaîne stables |
| `PublicAbsence` | Une absence comme la lit un visiteur |
| `AbsenceList` | Des absences gardées en mémoire |
| `Forwarder` | Trouve qui prend une réservation demandée à une ressource absente |
| `ForwardAnswer` | Qui la prend, les absences rencontrées et les ressources demandées |
| `OverlapAlert` | Les réservations acceptées qu'une absence chevauche |
| `Contract\AbsenceBook` | Le port des absences que garde l'application |

## Heures

| Type | Rôle |
|---|---|
| `ResourceAvailability` | Quand une ressource se réserve : heures habituelles, jours fériés, journées remplacées, absences |
| `DateException` | D'autres heures pour une journée, ou aucune |
| `CalendarDays` | Des jours écrits `Y-m-d`, et leur période sur une horloge |

## Jours fériés

| Type | Rôle |
|---|---|
| `Holidays\Holiday` | Un jour férié d'une année : clé, nom, jours |
| `Holidays\HolidayCalendar` | Les jours fériés où une ressource est fermée, moins ceux où elle travaille |
| `Holidays\AlmanacHolidays` | Des jours fériés calculés par `phil/almanac` |
| `Holidays\HolidayFeed` | Un calendrier de jours fériés publié à une adresse |
| `Holidays\HolidayEvent` | Un événement d'une journée entière d'un flux, répété ou non |
| `Holidays\HolidayExpander` | Étale des événements en jours fériés d'une période |
| `Holidays\FeedRefresher` | Relit les flux, et garde les derniers jours fériés quand l'un échoue |
| `Holidays\DailyRefresh` | Quand un flux est dû : une heure fixe chaque jour, et un délai après un échec |
| `Holidays\FeedState` | Les derniers jours fériés lus d'un flux, et son échec s'il y en a un |
| `Holidays\CalendarImportHolidays` | Lit un flux iCalendar avec `phil/calendar-import` |
| `Holidays\FeedProblem` | Pourquoi un flux n'a donné aucun jour férié |
| `Contract\HolidaySource` | Le port qui lit un flux |
| `Contract\FeedStateStore` | Le port qui garde les états |

## Exceptions

| Type | Rôle |
|---|---|
| `Exception\AvailabilityException` | Le marqueur de chaque exception de la bibliothèque |
| `Exception\InvalidAbsence` | Une absence impossible |
| `Exception\InvalidDay` | Un jour qui n'en est pas un, ou des jours dans le mauvais ordre |
| `Exception\InvalidDateException` | Des heures impossibles pour une journée |
| `Exception\InvalidHoliday` | Un jour férié, un calendrier ou un événement impossible |
| `Exception\InvalidFeed` | Un flux, son état ou son horaire impossible |
| `Exception\HolidaySourceFailed` | Un flux qui n'a donné aucun jour férié cette fois |
