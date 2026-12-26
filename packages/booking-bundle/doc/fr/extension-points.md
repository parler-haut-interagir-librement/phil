<!-- phil-dev source-sha256=2327ae1b263937f75d2e232248f59c1e794deefcfc4c4c56cba102acf6f2036e -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Prélever les frais | Implémentez `Phil\BookingBundle\Application\Contract\AppointmentCharges` et nommez le service dans `phil_booking.charges` |
| Offrir des types venus d'ailleurs que la configuration | Enregistrez votre propre service `Phil\BookingBundle\Application\AppointmentTypes`, construit par `new AppointmentTypes(...$types)` |
| Planifier des salles à partir de vos propres données | Donnez à `RoomShortage` et à `RoomOccupancy` des objets `Phil\Reservation\Booking` : ils ne lisent rien d'autre |
| Refuser les absences et les jours fériés | Implémentez `Phil\BookingBundle\Application\Contract\AwayPeriods` et nommez le service dans `phil_booking.away_periods` |
| Prendre les dépôts | Implémentez `Phil\BookingBundle\Application\Contract\AppointmentDeposits` et nommez le service dans `phil_booking.page.deposits` |
| Savoir qui est connecté sur la page | Implémentez `Phil\BookingBundle\Application\Contract\CurrentHolder` et nommez le service dans `phil_booking.page.holder` |
| Réagir à une réservation ou à une annulation | Écoutez `Phil\BookingBundle\Domain\Event\AppointmentBooked` et `AppointmentCancelled` : des identifiants, aucune donnée personnelle |

Une implémentation de `AppointmentCharges` passe `Charge::idempotencyKey()` à son fournisseur de paiement : une
annulation ou une absence reprise après un échec est prélevée une fois. Elle s'exécute après l'enregistrement de la
réservation : un prélèvement qui échoue laisse l'annulation faite, et l'appelant décide de le reprendre ou de noter
la dette.
