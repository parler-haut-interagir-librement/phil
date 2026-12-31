<!-- phil-dev source-sha256=26bda83327af8991bd538b8c91d530af0d9ee220036ddfca07f66083706eb5a6 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/availability-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.0-alpha - 2027-01-01

La prochaine version est 0.1.0-alpha.

### Ajouté

- Les absences des ressources de `phil/reservation-bundle`, respectées par toute nouvelle réservation au moyen de son port
  `ResourceHours`. Les réservations déjà faites restent ; la page de l'absence et l'événement `ReservationsOverlapped` les
  nomment.
- Un remplaçant, toujours nommé au visiteur quand il peut prendre la même demande.
- Le motif d'une absence, caché aux visiteurs et aux responsables tant que la case qui le montre n'est pas cochée, et une
  note privée que les visiteurs ne lisent jamais.
- Les dates à part : des heures qui remplacent celles de la semaine, ou un jour fermé.
- Les jours fériés lus une fois par jour dans des flux iCalendar, dont l'adresse reste dans la configuration, ou calculés par
  `phil/almanac-bundle`. Un flux en échec garde ses derniers jours fériés ; un flux dont l'état est abîmé repart de zéro et le
  dit. Ils sont lus à l'heure de `holidays.refresh.timezone`, UTC par défaut.
- Les pages d'une personne, pour ses propres absences, et d'un responsable, pour toutes les ressources. En anglais et en
  français.
- La fonction `availability_notice()` pour les pages d'une application, et les moments d'absence de `phil/booking-bundle`.
- Les absences dans les vues de `phil/calendar-bundle`, par le nom de la ressource seulement, quand c'est activé.
- `phil:availability:purge`, `phil:availability:refresh-holidays` et l'horaire `phil_availability`. Une absence est gardée 90
  jours après sa fin, ou aussi longtemps que le dit la configuration.
- L'export et l'effacement des absences d'une personne, avec `phil/privacy-bundle`.
