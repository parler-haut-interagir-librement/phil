<!-- phil-dev source-sha256=e1b16adcf4cb159ee977c4ae6e78036e7f4a5dbd8079a41a7cbfb118197bb42f -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Garder les absences dans une base de données | Implémentez `Phil\Availability\Contract\AbsenceBook` |
| Lire des jours fériés publiés dans un autre format qu'iCalendar | Implémentez `Phil\Availability\Contract\HolidaySource` ; `CalendarImportHolidays` lit iCalendar, voir [Jours fériés](holidays.md#lire-une-adresse-icalendar) |
| Garder ce qui a été lu de chaque flux | Implémentez `Phil\Availability\Contract\FeedStateStore`, avec `FeedState::toArray()` et `fromArray()` |
| Prendre ailleurs les heures habituelles | Passez n'importe quelle `Phil\Reservation\Contract\Availability` à `ResourceAvailability` |
| Ajouter des jours fériés d'une autre source | Passez vos propres objets `Holiday` à `HolidayCalendar` |
| Écrire les messages, dans n'importe quelle langue | Traduisez les valeurs d'`AbsenceReason` ; la bibliothèque n'en écrit aucun |
| Attraper les erreurs de la bibliothèque | Chaque exception implémente `Phil\Availability\Exception\AvailabilityException` |

Une `HolidaySource` lit une adresse tapée par une personne : elle doit refuser les réseaux privés, et borner le temps et
les octets d'une lecture. Le message de son `HolidaySourceFailed` est gardé : n'y mettez pas l'adresse.

La bibliothèque n'émet aucun événement : l'application émet les siens quand elle enregistre une absence ou lève une
alerte.
